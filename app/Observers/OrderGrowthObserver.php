<?php

namespace App\Observers;

use App\Jobs\NotifyNewOrder;
use App\Models\Order;
use App\Services\Growth\Automations;
use App\Services\Growth\Loyalty;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/** Watches orders so that order code does not have to know about marketing or notices. */
class OrderGrowthObserver implements ShouldHandleEventsAfterCommit
{
    public function created(Order $order): void
    {
        // Queued, so a slow push service never delays the sale.
        rescue(fn () => NotifyNewOrder::dispatch($order->id));
    }

    public function updated(Order $order): void
    {
        if (! $order->wasChanged('status')) {
            return;
        }
        // Money and stock are already saved. A problem here must never undo or hide that.
        rescue(function () use ($order) {
            if ($order->status === 'paid') {
                app(Loyalty::class)->orderPaid($order);
            }
            app(Automations::class)->orderChanged($order);
        });
    }
}
