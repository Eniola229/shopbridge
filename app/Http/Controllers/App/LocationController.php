<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\Commerce\Locations;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LocationController extends Controller
{
    public function index(Request $request, Locations $locations)
    {
        $id = $request->user()->business()->id;
        $locations->ensureMain($id);
        $term = '%'.addcslashes((string) $request->query('q'), '%_\\').'%';

        return view('app.locations.index', [
            'locations' => $locations,
            'places' => Locations::all($id),
            'enabled' => Locations::enabled($id),
            'manage' => $request->user()->canManageProducts(),
            'products' => Product::where('type', '!=', 'bundle')->where('name', 'like', $term)->orderBy('name')->paginate(15)->withQueryString(),
        ]);
    }

    public function store(Request $request, Locations $locations)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $id = $request->user()->business()->id;
        $locations->create($id, $this->data($request, $id));
        AuditLogger::log('location.created', null, [], ['name' => $request->input('name')]);

        return back()->with('status', 'Location added.');
    }

    public function update(Request $request, string $location)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $id = $request->user()->business()->id;
        $row = $this->find($id, $location);
        $data = $this->data($request, $id, $location);
        $data['active'] = $row->is_main || $request->boolean('active');
        DB::table('locations')->where('id', $location)->update($data + ['updated_at' => now()]);
        AuditLogger::log('location.updated', null, ['name' => $row->name], ['name' => $data['name']]);

        return back()->with('status', 'Location saved.');
    }

    /** Its stock goes back to the main location; the totals do not change. */
    public function destroy(Request $request, string $location)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $row = $this->find($request->user()->business()->id, $location);
        abort_if($row->is_main, 422, 'The main location cannot be removed.');
        DB::transaction(function () use ($location) {
            DB::table('orders')->where('location_id', $location)->update(['location_id' => null]);
            DB::table('locations')->where('id', $location)->delete();
        });
        AuditLogger::log('location.removed', null, ['name' => $row->name], []);

        return back()->with('status', 'Location removed. Its stock is now at the main location.');
    }

    public function transfer(Request $request, Product $product, Locations $locations)
    {
        $this->authorize('update', $product);
        abort_if($product->type === 'bundle', 422);
        $data = $request->validate([
            'variant' => ['nullable', 'string', 'max:120'], 'from' => ['required', 'uuid'], 'to' => ['required', 'uuid'], 'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);
        $locations->transfer($product, ($data['variant'] ?? '') ?: null, $data['from'], $data['to'], (int) $data['quantity']);
        AuditLogger::log('stock.transferred', $product, [], ['quantity' => (int) $data['quantity']]);

        return back()->with('status', 'Stock moved.');
    }

    /** Which location fills an order. */
    public function order(Request $request, Order $order, OrderService $orders)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $data = $request->validate(['location_id' => ['required', 'uuid']]);
        $this->find($order->business_id, $data['location_id']);
        $orders->setLocation($order, $data['location_id']);
        AuditLogger::log('order.location', $order, [], ['location_id' => $data['location_id']]);

        return back()->with('status', 'Fulfilment location changed.');
    }

    private function find(string $businessId, string $id): object
    {
        $row = DB::table('locations')->where(['id' => $id, 'business_id' => $businessId])->first();
        abort_unless($row, 404);

        return $row;
    }

    private function data(Request $request, string $businessId, ?string $ignore = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('locations', 'name')->where('business_id', $businessId)->ignore($ignore)],
            'address' => ['nullable', 'string', 'max:250'], 'city' => ['nullable', 'string', 'max:80'], 'country' => ['nullable', 'alpha', 'size:2'],
        ]);
        $data['country'] = isset($data['country']) ? strtoupper($data['country']) : null;

        return $data;
    }
}
