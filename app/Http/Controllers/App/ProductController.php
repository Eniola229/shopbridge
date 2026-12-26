<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Models\BundleItem;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use App\Services\PlanLimits;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $term = '%'.addcslashes((string) $request->query('q'), '%_\\').'%';

        return view('app.products.index', [
            'products' => Product::where('name', 'like', $term)
                ->when($request->boolean('low'), fn ($q) => $q->whereIn('id', Product::lowStockIds()))->latest()->paginate(20)->withQueryString(),
            'total' => Product::count(),
        ]);
    }

    public function export()
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['name', 'sku', 'category', 'price', 'currency', 'stock', 'status', 'type']);
            // Cells starting with = + - @ would run as formulas in a spreadsheet.
            $safe = fn ($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'".$v : $v;
            foreach (Product::orderBy('id')->lazy() as $p) {
                fputcsv($out, array_map($safe, [$p->name, $p->sku, $p->category, number_format($p->price_minor / 100, 2, '.', ''), $p->currency, $p->stock, $p->status, $p->type]));
            }
            fclose($out);
        }, 'products.csv', ['Content-Type' => 'text/csv']);
    }

    public function import(Request $request)
    {
        $this->authorize('create', Product::class);
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:1024']]);
        $in = fopen($request->file('file')->getRealPath(), 'r');
        $head = array_map(fn ($h) => strtolower(trim($h, " \xEF\xBB\xBF")), fgetcsv($in) ?: []);
        $added = $skipped = 0;
        $limit = app(PlanLimits::class)->limit('products');
        $room = $limit === null ? PHP_INT_MAX : max(0, $limit - PlanLimits::count(Product::class));
        while (($row = fgetcsv($in)) && $added + $skipped < 500) {
            $r = count($row) === count($head) ? array_combine($head, $row) : [];
            $v = validator($r, ['name' => 'required|max:190', 'price' => 'required|numeric|min:0|max:100000000', 'sku' => 'nullable|max:60', 'category' => 'nullable|max:80', 'stock' => 'nullable|integer|min:0|max:10000000']);
            if ($added >= $room || $v->fails() || (! empty($r['sku']) && Product::where('sku', $r['sku'])->exists())) {
                $skipped++;
                continue;
            }
            $imported = Product::create(['name' => $r['name'], 'price_minor' => (int) round($r['price'] * 100), 'sku' => ($r['sku'] ?? '') ?: null, 'category' => ($r['category'] ?? '') ?: null, 'stock' => ($r['stock'] ?? '') === '' ? null : (int) $r['stock'], 'status' => 'draft', 'currency' => $request->user()->business()->currency]);
            $this->opening($imported, app(InventoryService::class));
            $added++;
        }
        fclose($in);
        AuditLogger::log('product.imported', null, [], ['added' => $added, 'skipped' => $skipped]);

        return back()->with('status', "$added products added as drafts, $skipped rows skipped.");
    }

    public function create()
    {
        $this->authorize('create', Product::class);
        return $this->form(new Product(['status' => 'active', 'currency' => auth()->user()->business()->currency]));
    }

    public function store(ProductRequest $request, InventoryService $inventory)
    {
        app(PlanLimits::class)->ensureRoom('products', PlanLimits::count(Product::class), 'name');
        if ($request->input('type') === 'digital') {
            app(PlanLimits::class)->ensureEnabled('digital_products', 'type');
        }
        $product = DB::transaction(function () use ($request, $inventory) {
            $product = Product::create($request->columns() + ['currency' => $request->user()->business()->currency]);
            $this->opening($product, $inventory);

            return $product;
        });
        AuditLogger::log('product.created', $product);

        // A digital product is not ready until it has a file, so go straight to the upload page.
        if ($product->type === 'digital') {
            return redirect()->route('app.files.index', $product)->with('status', $product->name.' is saved. Now add the files buyers will download.');
        }

        return redirect()->route('app.products.index')->with('status', $product->name.' is saved.');
    }

    public function edit(Product $product)
    {
        $this->authorize('update', $product);
        if ($product->type === 'bundle') {
            return redirect()->route('app.bundles.edit', $product);
        }

        return $this->form($product);
    }

    public function update(ProductRequest $request, Product $product, InventoryService $inventory)
    {
        abort_if($product->type === 'bundle', 404);
        if ($request->input('type') === 'digital' && $product->type !== 'digital') {
            app(PlanLimits::class)->ensureEnabled('digital_products', 'type');
        }
        $before = $product->only(['price_minor', 'status']);
        DB::transaction(function () use ($request, $product, $inventory) {
            $current = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $new = $request->columns();
            $changes = [];
            // A stock box left as it was must not undo sales made while the form was open.
            $keep = function ($now, $submitted, $was, ?string $option) use (&$changes) {
                if ((string) $submitted === (string) $was) {
                    return $now;
                }
                if ($submitted !== null && (int) $submitted !== (int) $now) {
                    $changes[] = [$option, (int) $submitted - (int) $now, (int) $submitted];
                }

                return $submitted;
            };
            $new['stock'] = $keep($current->stock, $new['stock'], $request->input('stock_was'), null);
            $sent = array_values($request->validated('variants') ?? []);
            foreach ($new['variants'] as $i => $v) {
                $old = InventoryService::variant($current, $v['id']) ?? InventoryService::variant($current, $v['name']);
                if ($old) {
                    $new['variants'][$i]['stock'] = $keep($old['stock'] ?? null, $v['stock'], $sent[$i]['stock_was'] ?? null, $v['name']);
                } elseif ($v['stock'] !== null) {
                    $changes[] = [$v['name'], $v['stock'], $v['stock']];
                }
            }
            $product->setRawAttributes($current->getAttributes(), true)->update($new);
            foreach ($changes as [$option, $by, $after]) {
                $inventory->log($product, $option, $by, $after, 'manual_edit');
            }
        });
        AuditLogger::log('product.updated', $product, $before, $product->only(['price_minor', 'status']));

        return redirect()->route('app.products.index')->with('status', $product->name.' is saved.');
    }

    public function destroy(Product $product)
    {
        $this->authorize('delete', $product);
        $used = BundleItem::where('product_id', $product->id)->whereIn('bundle_id', Product::where('type', 'bundle')->select('id'))->exists();
        if ($used) {
            return back()->with('error', $product->name.' is part of a bundle. Remove it from the bundle first.');
        }
        AuditLogger::log('product.deleted', $product);
        // Free the SKU so it can be used again.
        $product->update(['sku' => null]);
        $product->delete();

        return back()->with('status', 'Product deleted.');
    }

    private function opening(Product $product, InventoryService $inventory): void
    {
        if ($product->stock !== null) {
            $inventory->log($product, null, $product->stock, $product->stock, 'opening');
        }
        foreach ($product->variants ?? [] as $v) {
            if ($v['stock'] !== null) {
                $inventory->log($product, $v['name'], $v['stock'], $v['stock'], 'opening');
            }
        }
    }

    private function form(Product $product)
    {
        return view('app.products.form', [
            'product' => $product,
            'categories' => Product::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
        ]);
    }
}
