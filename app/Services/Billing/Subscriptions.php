<?php

namespace App\Services\Billing;

use App\Mail\BillingMail;
use App\Mail\PlanChangedMail;
use App\Models\Coupon;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/** The only place a subscription gives or takes away a plan. Everything here is safe to run twice. */
class Subscriptions
{
    public function __construct(private BachsClient $bachs, private Pricing $pricing, private Invoices $invoices)
    {
    }

    /** Returns the Bachs checkout address. The plan is only given when the webhook confirms it. */
    public function checkout(User $user, string $businessId, Plan $plan, string $interval, ?Coupon $coupon = null): string
    {
        [$amount, $coupon] = $this->pricing->withCoupon($plan, $interval, $coupon);
        $trial = $user->trial_used_at ? 0 : (int) $plan->trial_days;
        $product = $this->product($plan, $interval, $amount, $trial);
        // A coupon that ends needs the normal price kept, to move to later.
        $ends = $coupon && $coupon->duration !== 'forever';

        $sub = Subscription::create([
            'business_id' => $businessId, 'user_id' => $user->id, 'plan_id' => $plan->id, 'interval' => $interval, 'status' => 'pending', 'amount_minor' => $amount, 'bachs_product_id' => $product,
            'coupon_id' => $coupon?->id, 'full_amount_minor' => $ends ? $this->pricing->price($plan, $interval) : null,
            'discount_left' => $ends ? ($coupon->duration === 'once' ? 1 : $coupon->periods) : null,
        ]);
        $checkout = $this->bachs->createCheckout([
            'product_cart' => [['product_id' => $product]],
            'customer' => ['email' => $user->email, 'name' => $user->name],
            'success_url' => route('app.billing.return'),
            'cancel_url' => route('app.billing.plans'),
            'reference' => $sub->id,
            'billing_currency' => 'USD',
            'metadata' => ['sb_sub' => $sub->id],
        ], 'checkout-'.$sub->id);
        $sub->update(['bachs_checkout_id' => $checkout['checkout_id'] ?? null]);

        return (string) ($checkout['checkout_url'] ?? throw new RuntimeException('Bachs returned no checkout address.'));
    }

    /** Upgrades are charged the difference now; downgrades settle on the next renewal. The webhook records the result. */
    public function change(Subscription $sub, Plan $plan, string $interval): void
    {
        $amount = $this->pricing->price($plan, $interval);
        $upgrade = $amount > $sub->amount_minor;
        $this->bachs->changeProduct($sub->bachs_subscription_id, $this->product($plan, $interval, $amount, 0), $upgrade ? 'invoice_now' : 'next_cycle');
        $sub->update(['interval' => $interval, 'amount_minor' => $amount, 'coupon_id' => null, 'discount_left' => null, 'full_amount_minor' => null]);
    }

    private function product(Plan $plan, string $interval, int $amount, int $trial): string
    {
        $mode = str_starts_with((string) config('billing.bachs.secret_key'), 'sk_live_') ? 'live' : 'sandbox';
        $key = hash('sha256', implode('|', [$mode, $plan->id, $interval, $amount, $trial]));
        $product = DB::table('billing_products')->where('key', $key)->value('bachs_product_id');
        if (! $product) {
            $product = $this->bachs->createProduct([
                'name' => $plan->name.' ('.($interval === 'year' ? 'Yearly' : 'Monthly').')',
                'price' => ['price_type' => 'fixed', 'currency' => 'USD', 'amount' => number_format($amount / 100, 2, '.', '')],
                'billing_cycle' => ['interval' => $interval, 'frequency' => 1],
            ] + ($trial ? ['trial_period' => ['interval' => 'day', 'frequency' => $trial]] : []), $key);
            DB::table('billing_products')->insertOrIgnore(['key' => $key, 'plan_id' => $plan->id, 'bachs_product_id' => $product]);
        }

        return $product;
    }

    /** Counts discounted periods, then moves the subscription to the normal price for later renewals. */
    private function coupon(Subscription $sub): void
    {
        if ($sub->status !== 'active' || ! $sub->current_period_start || ($sub->counted_period && $sub->counted_period >= $sub->current_period_start)) {
            return;
        }
        // The first paid period is the redemption.
        if ($sub->coupon_id && ! $sub->counted_period) {
            Coupon::whereKey($sub->coupon_id)->increment('redeemed');
        }
        $left = $sub->discount_left === null ? null : max(0, $sub->discount_left - 1);
        if ($left === 0 && $sub->full_amount_minor) {
            $plan = Plan::find($sub->plan_id);
            $product = $this->product($plan, $sub->interval, (int) $sub->full_amount_minor, 0);
            $this->bachs->changeProduct($sub->bachs_subscription_id, $product, 'none');
            $sub->fill(['amount_minor' => $sub->full_amount_minor, 'full_amount_minor' => null]);
        }
        $sub->fill(['discount_left' => $left, 'counted_period' => $sub->current_period_start])->save();
    }

    public function handle(string $type, array $data, Carbon $at): void
    {
        match ($type) {
            'checkout.completed' => $this->linked($data),
            'customer.subscription.created', 'customer.subscription.updated' => $this->sync($data, $at),
            'customer.subscription.deleted' => $this->sync($data, $at, 'canceled'),
            'refund.paid' => $this->refunded($data),
            'collection.succeeded' => $this->invoices->record((string) ($data['charge_id'] ?? '')),
            default => null,
        };
    }

    private function linked(array $data): void
    {
        if (($data['mode'] ?? null) !== 'subscription') {
            return;
        }
        // Throwing makes the job retry, in case this arrived before our own record was saved.
        $sub = Subscription::find($data['reference'] ?? '') ?? throw new RuntimeException('No local subscription for this checkout.');
        $sub->update(array_filter([
            'bachs_subscription_id' => $data['subscription']['subscription_id'] ?? null,
            'bachs_customer_id' => $data['customer']['customer_id'] ?? null,
        ]));
    }

    private function sync(array $data, Carbon $at, ?string $force = null): void
    {
        $found = Subscription::where('bachs_subscription_id', $data['subscription_id'] ?? '-')->first()
            ?? Subscription::find($data['metadata']['sb_sub'] ?? '')
            ?? throw new RuntimeException('No local subscription for '.($data['subscription_id'] ?? '?').'.');

        DB::transaction(function () use ($found, $data, $at, $force) {
            $sub = Subscription::whereKey($found->id)->lockForUpdate()->firstOrFail();
            // A refunded period stays taken back, and late events never undo newer ones.
            if ($sub->status === 'refunded' || ($sub->last_event_at && $at->lt($sub->last_event_at))) {
                return;
            }
            $date = fn ($v) => $v ? Carbon::parse($v) : null;
            $planId = DB::table('billing_products')->where('bachs_product_id', $data['product_id'] ?? '-')->value('plan_id') ?? $sub->plan_id;
            $status = $force ?? (string) ($data['status'] ?? $sub->status);
            $was = $sub->status;
            $sub->update([
                'bachs_subscription_id' => $data['subscription_id'] ?? $sub->bachs_subscription_id,
                'bachs_customer_id' => $data['customer']['customer_id'] ?? $sub->bachs_customer_id,
                'plan_id' => $planId, 'status' => $status,
                'trial_ends_at' => $date($data['trial_end'] ?? null),
                'current_period_start' => $date($data['current_period_start'] ?? null) ?? $sub->current_period_start,
                'current_period_end' => $date($data['current_period_end'] ?? null) ?? $sub->current_period_end,
                'cancel_at_period_end' => (bool) ($data['cancel_at_period_end'] ?? false),
                'last_event_at' => $at,
            ]);
            if ($status === 'trialing') {
                User::whereKey($sub->user_id)->whereNull('trial_used_at')->update(['trial_used_at' => now()]);
                \App\Services\Tracking\Tracking::event('trial_started', User::find($sub->user_id), [], 'trial-'.$sub->id);
            }
            in_array($status, Subscription::LIVE, true) ? $this->give($sub) : $this->take($sub);
            $this->coupon($sub);
            if ($was !== $status) {
                $this->tell($sub, $status);
            }
        });
    }

    /** A full refund takes back the period it paid for. A partial refund is recorded and changes nothing. */
    private function refunded(array $data): void
    {
        $charge = (string) ($data['charge_id'] ?? '');
        $payment = $this->bachs->getPayment($charge);
        if (empty($payment['subscription_id'])) {
            return; // not a subscription payment
        }
        $sub = Subscription::where('bachs_subscription_id', $payment['subscription_id'])->first()
            ?? throw new RuntimeException('Refund for a subscription we do not have yet.');

        $full = ($payment['status'] ?? '') === 'refunded'
            || (float) ($data['refunded_amount'] ?? 0) >= (float) ($payment['amount'] ?? PHP_INT_MAX);
        $start = isset($payment['invoice']['period_start']) ? Carbon::parse($payment['invoice']['period_start']) : null;
        $end = isset($payment['invoice']['period_end']) ? Carbon::parse($payment['invoice']['period_end']) : null;
        DB::table('billing_refunds')->updateOrInsert(['charge_id' => $charge], [
            'subscription_id' => $sub->id, 'full' => $full, 'invoice_id' => $payment['invoice']['invoice_id'] ?? null,
            'period_start' => $start, 'period_end' => $end, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('billing_invoices')->where('charge_id', $charge)->when($full, fn ($q) => $q->update(['refunded_at' => now()]));

        // A period that has already been used up has nothing left to remove.
        if (! $full || ($end && $end->isPast())) {
            return;
        }

        $first = DB::transaction(function () use ($sub, $start) {
            $locked = Subscription::whereKey($sub->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'refunded') {
                return false;
            }
            $locked->update(['status' => 'refunded', 'current_period_end' => $start ?? now(), 'trial_ends_at' => null]);
            User::whereKey($locked->user_id)->update(['plan_required' => true]);
            $this->take($locked);
            AuditLogger::log('subscription.refunded', null, [], ['subscription' => $locked->id]);

            return true;
        });
        if ($first && $user = User::find($sub->user_id)) {
            Mail::to($user->email)->queue(new BillingMail($user->name, 'Your subscription payment was refunded', 'The period that payment covered has been removed from your account. Choose a plan again whenever you are ready. Your data is kept.'));
        }

        // Stop future charges. If this fails the job retries, and access stays removed meanwhile.
        try {
            $this->bachs->cancelNow($sub->bachs_subscription_id);
        } catch (RuntimeException $e) {
            if (($this->bachs->getSubscription($sub->bachs_subscription_id)['status'] ?? '') !== 'canceled') {
                throw $e;
            }
        }
    }

    private function tell(Subscription $sub, string $status): void
    {
        $text = [
            'past_due' => ['A payment did not go through', 'We could not charge your card. Update it from the Billing page to keep your plan.'],
            'unpaid' => ['Your plan is paused', 'We could not collect payment. Your data is kept. Pay from the Billing page to continue.'],
            'canceled' => ['Your subscription has ended', 'Your plan has ended. Your data is kept, and you can choose a plan again whenever you like.'],
        ][$status] ?? null;
        if ($text && $user = User::find($sub->user_id)) {
            Mail::to($user->email)->queue(new BillingMail($user->name, ...$text));
        }
    }

    private function give(Subscription $sub): void
    {
        $changed = DB::table('businesses')->where('id', $sub->business_id)->where(fn ($q) => $q->whereNull('plan_id')->orWhere('plan_id', '!=', $sub->plan_id))->update(['plan_id' => $sub->plan_id]);
        \App\Services\Stores::sync($sub->business_id);
        if ($changed) {
            $user = User::find($sub->user_id);
            $plan = Plan::find($sub->plan_id);
            if ($user && $plan) {
                $limits = app(\App\Services\Features::class)->summary($plan->id);
                Mail::to($user->email)->queue(new PlanChangedMail($user->name, $plan->name, now()->format('j F Y'), $limits));
            }
        }
    }

    private function take(Subscription $sub): void
    {
        // Another live subscription for the same business keeps its plan.
        $other = Subscription::where('business_id', $sub->business_id)->whereKeyNot($sub->id)->whereIn('status', Subscription::LIVE)->exists();
        if (! $other && $sub->status !== 'pending') {
            DB::table('businesses')->where('id', $sub->business_id)->update(['plan_id' => null]);
            \App\Services\Stores::sync($sub->business_id);
        }
    }
}
