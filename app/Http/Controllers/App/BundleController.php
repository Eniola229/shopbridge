<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Upload;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BundleController extends Controller
{
    public function create()
    {
        $this->authorize('create', Product::class);

        return $this->form(new Product());
    }

    public function edit(Product $product)
    {
        $this->authorize('update', $product);
        abort_unless($product->type === 'bundle', 404);

        return $this->form($product);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Product::class);
        app(\App\Services\PlanLimits::class)->ensureRoom('products', \App\Services\PlanLimits::count(Product::class), 'name');

        return $this->save($request, new Product());
    }

    public function update(Request $request, Product $product)
    {
        $this->authorize('update', $product);
        abort_unless($product->type === 'bundle', 404);

        return $this->save($request, $product);
    }

    private function form(Product $bundle)
    {
        return view('app.bundles.form', [
            'bundle' => $bundle,
            'parts' => $bundle->exists ? $bundle->bundleItems : collect(),
            'products' => Product::where('type', '!=', 'bundle')->orderBy('name')->get(),
        ]);
    }

    private function save(Request $request, Product $bundle)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'], 'category' => ['nullable', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000000'], 'status' => ['required', Rule::in(['draft', 'active'])],
            'images' => ['nullable', 'array', 'max:8'], 'images.*' => ['string', Rule::in(Upload::where('purpose', 'product')->whereNotNull('verified_at')->pluck('r2_key'))],
            'parts' => ['required', 'array', 'max:20'], 'parts.*.choice' => ['nullable', 'string', 'max:200'], 'parts.*.quantity' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $parts = [];
        foreach ($data['parts'] as $row) {
            if (empty($row['choice'])) {
                continue;
            }
            [$id, $key] = array_pad(explode('|', $row['choice'], 2), 2, null);
            // The tenant scope means another business's product is simply not found.
            $product = Product::where('type', '!=', 'bundle')->find($id);
            if (! $product || ($product->variants && ! InventoryService::variant($product, $key)) || (! $product->variants && $key)) {
                throw ValidationException::withMessages(['parts' => 'Choose a product, and its option where it has options.']);
            }
            $slot = $id.'|'.$key;
            $parts[$slot] = ['product_id' => $id, 'variant_key' => $key, 'quantity' => ($parts[$slot]['quantity'] ?? 0) + (int) ($row['quantity'] ?? 1)];
        }
        if (array_sum(array_column($parts, 'quantity')) < 2) {
            throw ValidationException::withMessages(['parts' => 'A bundle needs at least two items.']);
        }

        DB::transaction(function () use ($bundle, $data, $parts, $request) {
            $bundle->fill([
                'name' => $data['name'], 'category' => $data['category'] ?? null, 'description' => $data['description'] ?? null,
                'price_minor' => (int) round($data['price'] * 100), 'status' => $data['status'], 'type' => 'bundle',
                'images' => array_values($data['images'] ?? []), 'variants' => [], 'stock' => null,
                'currency' => $bundle->currency ?: $request->user()->business()->currency,
            ])->save();
            $bundle->bundleItems()->delete();
            foreach ($parts as $part) {
                $bundle->bundleItems()->create($part);
            }
        });
        AuditLogger::log('bundle.saved', $bundle);

        return redirect()->route('app.products.index')->with('status', $bundle->name.' is saved.');
    }
}
