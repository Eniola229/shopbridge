<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\Commerce\GiftCards;
use App\Services\Commerce\Subscribers;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RunShopTasks extends Command
{
    protected $signature = 'shopbridge:shop-tasks';

    protected $description = 'Make subscription orders and return gift card money held by unpaid orders';

    public function handle(Subscribers $subscribers, GiftCards $cards): int
    {
        $subscribers->run();

        $stale = DB::table('orders')->where('status', 'pending_payment')->whereNotNull('gift_card_id')->where('gift_applied_at', '<', now()->subHours(48))->pluck('id');
        foreach (Order::withoutGlobalScope('business')->whereIn('id', $stale)->get() as $order) {
            $cards->release($order);
        }
        DB::table('product_subscriptions')->where('status', 'pending')->where('created_at', '<', now()->subDays(7))->delete();

        return self::SUCCESS;
    }
}
