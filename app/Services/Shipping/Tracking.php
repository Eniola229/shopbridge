<?php

namespace App\Services\Shipping;

use App\Models\Connection;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\OrderService;
use Illuminate\Support\Facades\Http;

class Tracking
{
    private const PATH = ['paid', 'processing', 'ready_for_shipment', 'shipped', 'delivered'];

    public function __construct(private Easyship $easyship, private OrderService $orders)
    {
    }

    public function refresh(Shipment $s): void
    {
        $c = Connection::withoutGlobalScopes()->find($s->connection_id);
        if (! $c || ! $s->provider_ref) {
            return;
        }
        if ($s->provider === 'easyship') {
            $d = $this->easyship->details($c, $s->provider_ref);
            $state = strtolower($d['state']);
            $status = match (true) {
                $state === 'delivered' => 'delivered',
                str_contains($state, 'transit') || str_contains($state, 'out_for_delivery') || str_contains($state, 'collected') => 'in_transit',
                default => null,
            };
            $changes = array_filter(['tracking_number' => $d['tracking_number'], 'tracking_url' => $d['tracking_url'], 'label_url' => $d['label_url']]);
        } else {
            $row = Http::withToken($c->secret)->acceptJson()->timeout(25)->get('https://api.shipbubble.com/v1/shipping/labels/list/'.rawurlencode($s->provider_ref))->json('data.results.0') ?? [];
            $status = ['picked_up' => 'in_transit', 'completed' => 'delivered', 'cancelled' => 'failed'][$row['status'] ?? ''] ?? null;
            $changes = array_filter(['tracking_number' => $row['courier']['tracking_code'] ?? null, 'tracking_url' => $row['tracking_url'] ?? null]);
        }
        $s->update($changes + ($status ? ['status' => $status] : []));
        $this->advance($s);
    }

    /** Walks the order forward one allowed step at a time, and emails the customer only for the step reached. */
    public function advance(Shipment $s): void
    {
        $target = ['in_transit' => 'shipped', 'delivered' => 'delivered'][$s->status] ?? null;
        $order = Order::withoutGlobalScopes()->find($s->order_id);
        if (! $target || ! $order) {
            return;
        }
        $at = array_search($order->status, self::PATH, true);
        $end = array_search($target, self::PATH, true);
        while ($at !== false && $at < $end) {
            $next = self::PATH[++$at];
            if (! in_array($next, Order::FLOW[$order->status], true)) {
                break;
            }
            $this->orders->move($order, $next, $next === $target);
            $order->refresh();
        }
    }
}
