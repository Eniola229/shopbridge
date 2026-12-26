<?php

namespace App\Services\Payments;

use App\Contracts\PaymentProvider;
use App\Models\Order;
use App\Models\Payment;
use App\Services\OrderService;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public const DRIVERS = ['paystack' => Paystack::class, 'stripe' => Stripe::class, 'flutterwave' => Flutterwave::class, 'bachs' => Bachs::class];

    public const NAMES = ['paystack' => 'Paystack', 'stripe' => 'Stripe', 'flutterwave' => 'Flutterwave', 'bachs' => 'Bachs'];

    public function __construct(private OrderService $orders)
    {
    }

    public function driver(string $provider): PaymentProvider
    {
        return app(self::DRIVERS[$provider]);
    }

    /** The only way an order becomes paid online: the provider itself confirms the money. */
    public function confirm(Payment $payment): bool
    {
        if ($payment->status !== 'pending') {
            return $payment->status === 'paid';
        }
        $connection = \App\Models\Connection::withoutGlobalScopes()->findOrFail($payment->connection_id);
        $result = $this->driver($payment->provider)->verify($connection, $payment);
        if (! $result) {
            return false;
        }

        $order = DB::transaction(function () use ($payment, $result) {
            $locked = Payment::withoutGlobalScopes()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                return null;
            }
            $order = Order::withoutGlobalScopes()->whereKey($locked->order_id)->lockForUpdate()->firstOrFail();
            // Money that does not match, or arrives for a changed or cancelled order, is held for the seller to look at.
            $good = $order->status === 'pending_payment' && $result['currency'] === $order->currency && $result['amount_minor'] >= $order->amountDue();
            $locked->update(['status' => $good ? 'paid' : 'review', 'paid_at' => now()]);

            return $good ? $order : null;
        });
        $payment->refresh();
        if ($order) {
            // Paid in full through an older payment link: the gift card money goes back.
            if ($order->gift_minor && $result['amount_minor'] >= (int) $order->total_minor) {
                app(\App\Services\Commerce\GiftCards::class)->release($order);
            }
            $this->orders->move($order, 'paid', true);
        }

        return $payment->status === 'paid';
    }
}
