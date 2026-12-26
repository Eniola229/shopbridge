<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Features;
use App\Services\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Public: a customer proves an order is theirs with its reference and their email or phone, on every request. */
class TrackController extends Controller
{
    public function show(string $business)
    {
        return view('site.track', ['shop' => $this->shop($business), 'order' => null]);
    }

    public function find(Request $request, string $business)
    {
        $shop = $this->shop($business);

        return $this->page($shop, $this->order($request, $business));
    }

    public function request(Request $request, string $business)
    {
        $shop = $this->shop($business);
        abort_unless($this->allowed('returns', $business), 403);
        $data = $request->validate(['type' => 'required|in:return,refund', 'reason' => 'required|string|max:1000']);
        $order = $this->order($request, $business);
        abort_unless($order, 404);

        DB::transaction(function () use ($order, $business, $data) {
            // Locking the order stops two submissions both passing the "already open" check.
            $locked = Order::withoutGlobalScope('business')->lockForUpdate()->find($order->id);
            $open = DB::table('return_requests')->where(['order_id' => $order->id, 'status' => 'open'])->exists();
            if (! $open && in_array($locked->status, ['paid', 'processing', 'ready_for_shipment', 'shipped', 'delivered'], true)) {
                DB::table('return_requests')->insert($data + ['id' => (string) Str::orderedUuid(), 'business_id' => $business, 'order_id' => $order->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return $this->page($shop, $order->refresh());
    }

    private function shop(string $id): object
    {
        $shop = DB::table('businesses')->where('id', $id)->whereNull('deleted_at')->first();
        abort_unless($shop && $this->allowed('order_tracking', $id) && ! \App\Services\PlanStatus::lapsed($id), 404);

        return $shop;
    }

    private function allowed(string $feature, string $business): bool
    {
        return app(Features::class)->for($feature, PlanLimits::root($business))['enabled'];
    }

    private function order(Request $request, string $business): ?Order
    {
        $data = $request->validate(['reference' => 'required|string|max:20', 'contact' => 'required|string|max:190']);
        $order = Order::withoutGlobalScope('business')->where('business_id', $business)->where('reference', trim($data['reference']))->first();
        if (! $order) {
            return null;
        }
        $c = DB::table('customers')->where('id', $order->customer_id)->first();
        $given = Str::lower(trim($data['contact']));
        $digits = fn ($v) => preg_replace('/\D/', '', (string) $v);
        $match = ($c->email && Str::lower($c->email) === $given)
            || (strlen($digits($given)) >= 7 && $digits($c->phone) === $digits($given));

        return $match ? $order : null;
    }

    private function page(object $shop, ?Order $order)
    {
        return view('site.track', [
            'shop' => $shop,
            'order' => $order,
            'missing' => ! $order,
            'items' => $order ? DB::table('order_items')->where('order_id', $order->id)->get() : [],
            'shipments' => $order ? DB::table('shipments')->where('order_id', $order->id)->get() : [],
            'return' => $order ? DB::table('return_requests')->where('order_id', $order->id)->orderByDesc('created_at')->first() : null,
            'canReturn' => $this->allowed('returns', $shop->id),
        ]);
    }
}
