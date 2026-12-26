<?php

namespace App\Services\Commerce;

use App\Mail\ShopMail;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Repeat orders. No card is stored or charged: each cycle makes an order and emails its payment link. */
class Subscribers
{
    public const EVERY = ['week' => 'Every week', 'month' => 'Every month'];

    public static function due(Carbon $start, string $every, int $cycles): Carbon
    {
        return $every === 'week' ? $start->copy()->addWeeks($cycles) : $start->copy()->addMonthsNoOverflow($cycles);
    }

    public static function cancelUrl(object $sub): string
    {
        return URL::signedRoute('subscription.cancel', ['business' => $sub->business_id, 'subscription' => $sub->id]);
    }

    /** The first payment starts the subscription, so nobody can sign another person up for emails. */
    public function activate(Order $order): void
    {
        $sub = DB::table('product_subscriptions')->where(['first_order_id' => $order->id, 'status' => 'pending'])->first();
        if (! $sub) {
            return;
        }
        $now = now();
        $done = DB::table('product_subscriptions')->where(['id' => $sub->id, 'status' => 'pending'])->update([
            'status' => 'active', 'started_at' => $now, 'cycles' => 1, 'next_order_at' => self::due($now, $sub->every, 1), 'updated_at' => $now,
        ]);
        $customer = $order->customer;
        if ($done && $customer?->email) {
            $shop = Business::findOrFail($sub->business_id);
            Mail::to($customer->email)->queue(new ShopMail('Your subscription with '.$shop->name,
                'Your subscription has started. We will email you a payment link '.strtolower(self::EVERY[$sub->every]).'. Nothing is charged automatically.',
                self::cancelUrl($sub), 'Cancel this subscription'));
        }
    }

    /** Called by the scheduler. */
    public function run(): void
    {
        $ids = DB::table('product_subscriptions')->where('status', 'active')->where('next_order_at', '<=', now())->limit(200)->pluck('id');
        foreach ($ids as $id) {
            try {
                $this->renew($id);
            } catch (\Throwable $e) {
                report($e);
            } finally {
                app()->forgetInstance('tenancy.business');
            }
        }
    }

    private function renew(string $id): void
    {
        $sub = DB::table('product_subscriptions')->where('id', $id)->first();
        // While the plan does not allow it, the subscription waits unchanged.
        if (! $sub || ! Gate::allows($sub->business_id, 'product_subscriptions') || ! Gate::allows($sub->business_id, 'merchant_payments')) {
            return;
        }
        app()->instance('tenancy.business', $sub->business_id);
        $cycles = $sub->cycles;
        $start = Carbon::parse($sub->started_at);
        do {
            $cycles++;
        } while (self::due($start, $sub->every, $cycles)->lte(now()));
        // Claim this cycle first, so a second worker cannot make a second order.
        if (! DB::table('product_subscriptions')->where(['id' => $id, 'status' => 'active', 'cycles' => $sub->cycles])
            ->update(['cycles' => $cycles, 'next_order_at' => self::due($start, $sub->every, $cycles), 'updated_at' => now()])) {
            return;
        }

        $last = Order::find($sub->last_order_id);
        $missed = 0;
        if ($last?->status === 'pending_payment') {
            app(OrderService::class)->move($last, 'cancelled');
            $missed = $sub->missed + 1;
        } elseif ($last?->status === 'cancelled') {
            $missed = $sub->missed;
        }
        $customer = Customer::find($sub->customer_id);
        if (! $customer?->email || $missed >= 3) {
            DB::table('product_subscriptions')->where('id', $id)->update(['status' => 'cancelled', 'missed' => $missed, 'problem' => $missed >= 3 ? 'Stopped after 3 unpaid orders.' : 'The customer has no email.']);

            return;
        }
        try {
            $order = app(OrderService::class)->create($customer, [['product_id' => $sub->product_id, 'variant' => $sub->variant_key, 'quantity' => $sub->quantity]], 'Subscription renewal', public: true);
        } catch (ValidationException $e) {
            DB::table('product_subscriptions')->where('id', $id)->update(['missed' => $missed, 'problem' => Str::limit(collect($e->errors())->flatten()->first(), 240)]);

            return;
        }
        $order->update(['pay_token' => Str::random(40)]);
        DB::table('product_subscriptions')->where('id', $id)->update(['last_order_id' => $order->id, 'missed' => $missed, 'problem' => null]);
        $shop = Business::findOrFail($sub->business_id);
        Mail::to($customer->email)->queue(new ShopMail('Your next order from '.$shop->name,
            'Order '.$order->reference.' is ready. Total: '.$order->currency.' '.number_format($order->total_minor / 100, 2).".\n\nTo cancel your subscription, open this link: ".self::cancelUrl($sub),
            route('pay.show', $order->pay_token), 'Pay now'));
    }
}
