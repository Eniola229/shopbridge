<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Connection;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Features;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The public payment page and the providers' webhooks. No sign-in: every lookup names its business. */
class PayController extends Controller
{
    public function __construct(private PaymentService $payments)
    {
        // A signed-in seller paying at another shop must not have the lookups limited to their own.
        app()->instance('tenancy.public', true);
    }

    public function show(string $token)
    {
        $order = $this->order($token);
        app()->setLocale($order->locale ?: 'en');

        return view('pay.show', [
            'order' => $order, 'items' => $order->items()->get(), 'business' => Business::findOrFail($order->business_id), 'token' => $token,
            'connections' => $this->available($order),
            'paid' => Payment::where('order_id', $order->id)->where('status', 'paid')->exists() || ! in_array($order->status, ['pending_payment', 'cancelled'], true),
        ]);
    }

    public function start(Request $request, string $token)
    {
        $order = $this->order($token);
        abort_if(\App\Services\PlanStatus::lapsed($order->business_id), 404);
        abort_unless($order->status === 'pending_payment' && $order->amountDue() > 0, 409);
        $data = $request->validate(['connection' => ['required', 'uuid'], 'email' => ['required', 'email', 'max:190']]);
        $connection = $this->available($order)->firstWhere('id', $data['connection']) ?? abort(404);
        $payment = Payment::forceCreate([
            'business_id' => $order->business_id, 'order_id' => $order->id, 'connection_id' => $connection->id, 'provider' => $connection->provider,
            'reference' => 'PAY-'.Str::upper(Str::random(20)), 'amount_minor' => $order->amountDue(), 'currency' => $order->currency,
        ]);
        try {
            $started = $this->payments->driver($connection->provider)->start($connection, $payment, $data['email'], $order->customer?->name ?: 'Customer', route('pay.return', [$token, $payment->reference]));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Payment could not be started. Please try again or contact the seller.');
        }
        $payment->update(['provider_ref' => $started['ref']]);

        return view('app.billing.go', ['url' => $started['url']]);
    }

    public function gift(Request $request, string $token, \App\Services\Commerce\GiftCards $cards, \App\Services\OrderService $orders)
    {
        $order = $this->order($token);
        abort_if(\App\Services\PlanStatus::lapsed($order->business_id), 404);
        $data = $request->validate(['gift_card' => 'required|string|max:20']);
        $cards->apply($order, $data['gift_card']);
        if ($order->amountDue() === 0) {
            $orders->move($order, 'paid', true);
        }

        return back();
    }

    public function return(string $token, string $reference)
    {
        $order = $this->order($token);
        $payment = Payment::where('order_id', $order->id)->where('reference', $reference)->firstOrFail();
        try {
            $this->payments->confirm($payment);
        } catch (\Throwable $e) {
            report($e); // the webhook will confirm it
        }

        return view('pay.done', ['status' => $payment->fresh()->status, 'token' => $token]);
    }

    public function webhook(Request $request, string $provider, string $connection)
    {
        $c = Connection::where('provider', $provider)->whereKey($connection)->first();
        abort_unless($c && isset(PaymentService::DRIVERS[$provider]), 404);
        $driver = $this->payments->driver($provider);
        abort_unless($driver->signed($c, $request), 400, 'Invalid signature');
        $reference = $driver->reference((array) json_decode($request->getContent(), true));
        // Looked up through this connection, so one merchant's webhook can never touch another's payment.
        $payment = $reference ? Payment::where('connection_id', $c->id)->where('reference', $reference)->first() : null;
        if ($payment) {
            // A failure answers with an error, so the provider sends it again.
            $this->payments->confirm($payment);
        }

        return response()->json(['ok' => true]);
    }

    private function order(string $token): Order
    {
        return Order::where('pay_token', $token)->firstOrFail();
    }

    private function available(Order $order)
    {
        if (\App\Services\PlanStatus::lapsed($order->business_id) || ! app(Features::class)->for('merchant_payments', $order->business_id)['enabled']) {
            return collect();
        }

        return Connection::where('business_id', $order->business_id)->whereIn('provider', array_keys(PaymentService::DRIVERS))->get();
    }
}
