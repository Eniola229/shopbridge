<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Services\Billing\BachsClient;
use App\Services\Billing\Subscriptions;
use Illuminate\Console\Command;

/** Catches subscriptions that ran out without Bachs telling us. The expiry email goes out with the status change. */
class ReconcileSubscriptions extends Command
{
    protected $signature = 'shopbridge:reconcile-subscriptions';

    protected $description = 'Check subscriptions whose paid period has passed';

    public function handle(BachsClient $bachs, Subscriptions $subscriptions): int
    {
        if (! $bachs->configured()) {
            return self::SUCCESS;
        }
        // A day of grace gives the renewal webhook time to arrive.
        $late = Subscription::whereIn('status', Subscription::LIVE)->whereNotNull('bachs_subscription_id')
            ->where('current_period_end', '<', now()->subDay())->get();
        foreach ($late as $sub) {
            try {
                // Bachs is asked first; if it cannot be reached, nobody is cut off.
                $data = ['subscription_id' => $sub->bachs_subscription_id] + $bachs->getSubscription($sub->bachs_subscription_id);
                $ended = ! empty($data['cancel_at_period_end']) && ! empty($data['current_period_end']) && now()->gt($data['current_period_end']);
                $subscriptions->handle($ended || ($data['status'] ?? '') === 'canceled' ? 'customer.subscription.deleted' : 'customer.subscription.updated', $data, now());
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return self::SUCCESS;
    }
}
