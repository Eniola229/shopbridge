<?php

namespace App\Services\Billing;

use App\Mail\BillingMail;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

class Invoices
{
    public function __construct(private BachsClient $bachs)
    {
    }

    /** One invoice and one receipt per successful subscription charge. */
    public function record(string $chargeId): void
    {
        $payment = $this->bachs->getPayment($chargeId);
        if (empty($payment['subscription_id'])) {
            return;
        }
        $sub = Subscription::where('bachs_subscription_id', $payment['subscription_id'])->first()
            ?? throw new RuntimeException('Payment for a subscription we have not linked yet.');
        $date = fn ($v) => $v ? Carbon::parse($v) : null;
        $amount = (int) round((float) ($payment['amount'] ?? 0) * 100);
        $new = DB::table('billing_invoices')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'number' => 'INV-'.now()->format('Ym').'-'.Str::upper(Str::random(8)), 'charge_id' => $chargeId,
            'subscription_id' => $sub->id, 'business_id' => $sub->business_id, 'plan_name' => Plan::find($sub->plan_id)?->name ?? 'Plan',
            'amount_minor' => $amount, 'currency' => $payment['currency'] ?? 'USD',
            'period_start' => $date($payment['invoice']['period_start'] ?? null), 'period_end' => $date($payment['invoice']['period_end'] ?? null), 'paid_at' => now(),
        ]);
        if ($new && $user = User::find($sub->user_id)) {
            if ($amount > 0) {
                $money = ['value' => $amount / 100, 'currency' => $payment['currency'] ?? 'USD'];
                $first = DB::table('billing_invoices')->where('business_id', $sub->business_id)->where('amount_minor', '>', 0)->count() === 1;
                // Renewals are reported from the server only.
                \App\Services\Tracking\Tracking::event('purchase', $user, $money, 'purchase-'.$chargeId, $first);
                if ($first) {
                    \App\Services\Tracking\Tracking::event('subscription_started', $user, $money, 'subscribe-'.$chargeId);
                }
            }
            Mail::to($user->email)->queue(new BillingMail($user->name, 'Payment received', 'We received '.($payment['currency'] ?? 'USD').' '.number_format($amount / 100, 2).' for your subscription. The invoice is on your Billing page.'));
        }
    }
}
