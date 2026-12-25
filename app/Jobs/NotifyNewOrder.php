<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\User;
use App\Services\Notify\Notifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

class NotifyNewOrder implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(public string $orderId)
    {
    }

    public function handle(Notifier $notifier): void
    {
        $order = Order::withoutGlobalScope('business')->find($this->orderId);
        if (! $order) {
            return;
        }
        $ids = DB::table('business_members')->where('business_id', $order->business_id)->whereIn('role', ['owner', 'manager'])->pluck('user_id');
        foreach (User::whereIn('id', $ids)->get() as $u) {
            $notifier->send($u, 'order', 'New order '.$order->reference, 'A new order has come in.', route('app.orders.show', $order->id, false));
        }
    }
}
