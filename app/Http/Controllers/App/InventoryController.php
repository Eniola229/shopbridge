<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\Commerce\Locations;
use App\Services\InventoryService;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public const REASONS = ['received' => 'New stock arrived', 'returned' => 'Customer return', 'damaged' => 'Damaged or lost', 'correction' => 'Count correction'];

    public function index(Request $request)
    {
        $term = '%'.addcslashes((string) $request->query('q'), '%_\\').'%';

        return view('app.inventory.index', [
            'products' => Product::where('type', '!=', 'bundle')->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('sku', 'like', $term))
                ->when($request->boolean('low'), fn ($q) => $q->whereIn('id', Product::lowStockIds()))->orderBy('name')->paginate(20)->withQueryString(),
            'movements' => $this->movements($request)->limit(50)->get(),
            'places' => Locations::all($request->user()->business()->id),
        ]);
    }

    public function adjust(Request $request, Product $product, InventoryService $inventory)
    {
        $this->authorize('update', $product);
        abort_if($product->type === 'bundle', 422, 'A bundle takes its stock from the items inside.');
        $data = $request->validate([
            'variant' => ['nullable', 'string', 'max:120'], 'change' => ['required', 'integer', 'not_in:0', 'between:-1000000,1000000'],
            'reason' => ['required', 'in:'.implode(',', array_keys(self::REASONS))], 'note' => ['nullable', 'string', 'max:190'],
            'location_id' => ['nullable', 'uuid'],
        ]);
        $done = DB::transaction(function () use ($data, $product, $inventory) {
            $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();

            return $inventory->change($locked, ($data['variant'] ?? '') ?: null, (int) $data['change'], $data['reason'], $data['note'] ?? null, null, $data['location_id'] ?? null);
        });
        if ($done) {
            AuditLogger::log('stock.adjusted', $product, [], ['change' => (int) $data['change'], 'reason' => $data['reason']]);
        }

        return back()->with($done ? 'status' : 'error', $done ? 'Stock updated.' : 'This product does not track stock. Set a stock number on the product first.');
    }

    public function export(Request $request)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $rows = $this->movements($request)->get()->map(fn ($m) => [$m->created_at, $m->product, $m->variant, (int) $m->change, (int) $m->stock_after, $m->reason, $m->note, $m->actor, $m->location]);

        return Csv::download('stock-history.csv', ['date', 'product', 'option', 'change', 'stock_after', 'reason', 'note', 'by', 'location'], $rows);
    }

    /** A raw query, so it names the business itself. */
    private function movements(Request $request)
    {
        return DB::table('inventory_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')
            ->where('m.business_id', $request->user()->business()->id)
            ->when($request->query('product'), fn ($q, $id) => $q->where('m.product_id', $id))
            ->orderByDesc('m.created_at')->orderByDesc('m.id')->select('m.*', 'p.name as product');
    }
}
