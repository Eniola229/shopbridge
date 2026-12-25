<?php

namespace App\Services\Growth;

use App\Models\Customer;
use App\Models\Discount;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Points: one for each paid order. At the chosen number the customer gets a single-use code.
 * Referrals: each customer can have a code for friends; when a friend pays, the owner of the code is rewarded.
 */
class Loyalty
{
    public function __construct(private Messenger $messenger)
    {
    }

    public static function settings(string $businessId): array
    {
        $row = DB::table('automations')->where(['business_id' => $businessId, 'key' => 'loyalty'])->first();

        return ['enabled' => (bool) ($row->enabled ?? false)] + (json_decode((string) ($row->config ?? ''), true) ?: []) + ['orders' => 5, 'reward' => 10, 'friend' => 10];
    }

    public function orderPaid(Order $order): void
    {
        $s = self::settings($order->business_id);
        if (! $s['enabled'] || ! Gate::allows($order->business_id, 'loyalty_referrals')) {
            return;
        }
        // Once per order, however often its status is saved.
        if (! DB::table('automation_sends')->insertOrIgnore(['id' => (string) Str::orderedUuid(), 'business_id' => $order->business_id, 'key' => 'loyalty', 'subject' => $order->id, 'customer_id' => $order->customer_id, 'created_at' => now(), 'updated_at' => now()])) {
            return;
        }
        $previous = app()->bound('tenancy.business') ? app('tenancy.business') : null;
        app()->instance('tenancy.business', $order->business_id);
        try {
            $buyer = Customer::find($order->customer_id);
            if ($buyer) {
                $points = DB::transaction(function () use ($buyer, $s) {
                    $c = Customer::whereKey($buyer->id)->lockForUpdate()->first();
                    $c->points++;
                    $reached = $c->points >= $s['orders'];
                    if ($reached) {
                        $c->points = 0;
                    }
                    $c->save();

                    return $reached;
                });
                if ($points) {
                    $this->reward($buyer, $s['reward'], 'Thank you for buying again.');
                }
            }
            $referrer = $order->discount_code ? Customer::where('referral_code', $order->discount_code)->first() : null;
            if ($referrer && $referrer->id !== $order->customer_id) {
                $this->reward($referrer, $s['reward'], 'A friend used your code.');
            }
        } finally {
            $previous ? app()->instance('tenancy.business', $previous) : app()->forgetInstance('tenancy.business');
        }
    }

    public function referralCode(Customer $c): string
    {
        if (! $c->referral_code) {
            $s = self::settings($c->business_id);
            $code = 'FR'.Str::upper(Str::random(7));
            $this->discount($c->business_id, $code, $s['friend'], null);
            $c->forceFill(['referral_code' => $code])->save();
        }

        return $c->referral_code;
    }

    private function reward(Customer $c, int $percent, string $why): void
    {
        $code = 'TY'.Str::upper(Str::random(7));
        $this->discount($c->business_id, $code, $percent, 1);
        $this->messenger->send($c, 'Your reward', $why.' Use code '.$code.' for '.$percent.' percent off your next order.', false);
    }

    private function discount(string $business, string $code, int $percent, ?int $uses): void
    {
        $d = new Discount(['code' => $code, 'type' => 'percent', 'value' => $percent, 'min_minor' => 0, 'max_uses' => $uses, 'active' => true]);
        $d->business_id = $business;
        $d->save();
    }
}
