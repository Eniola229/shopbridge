<?php

namespace App\Services\Payments;

use App\Contracts\PaymentProvider;
use App\Models\Connection;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Stripe implements PaymentProvider
{
    private function api(Connection $c)
    {
        return Http::withToken($c->secret)->baseUrl('https://api.stripe.com')->acceptJson()->timeout(20);
    }

    public function start(Connection $c, Payment $p, string $email, string $name, string $returnUrl): array
    {
        $amount = in_array($p->currency, Money::WHOLE, true) ? intdiv($p->amount_minor, 100) : $p->amount_minor;
        $r = $this->api($c)->asForm()->withHeaders(['Idempotency-Key' => $p->reference])->post('/v1/checkout/sessions', [
            'mode' => 'payment', 'client_reference_id' => $p->reference, 'customer_email' => $email,
            'success_url' => $returnUrl, 'cancel_url' => $returnUrl,
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => strtolower($p->currency), 'unit_amount' => $amount, 'product_data' => ['name' => 'Order payment']]]],
        ]);

        return ['url' => $r->json('url') ?? throw new RuntimeException('Stripe refused the payment (HTTP '.$r->status().').'), 'ref' => $r->json('id')];
    }

    public function verify(Connection $c, Payment $p): ?array
    {
        if (! $p->provider_ref) {
            return null;
        }
        $r = $this->api($c)->get('/v1/checkout/sessions/'.rawurlencode($p->provider_ref));
        if ($r->json('payment_status') !== 'paid') {
            return null;
        }
        $total = (int) $r->json('amount_total');

        return ['amount_minor' => in_array($p->currency, Money::WHOLE, true) ? $total * 100 : $total, 'currency' => strtoupper((string) $r->json('currency'))];
    }

    public function signed(Connection $c, Request $request): bool
    {
        $header = (string) $request->header('Stripe-Signature');
        if (! $c->webhook_secret || ! preg_match('/t=(\d+)/', $header, $t) || abs(time() - $t[1]) > 300) {
            return false;
        }
        preg_match_all('/v1=([0-9a-f]+)/', $header, $sigs);
        $want = hash_hmac('sha256', $t[1].'.'.$request->getContent(), $c->webhook_secret);

        return (bool) array_filter($sigs[1], fn ($s) => hash_equals($want, $s));
    }

    public function reference(array $body): ?string
    {
        return str_starts_with($body['type'] ?? '', 'checkout.session.') ? ($body['data']['object']['client_reference_id'] ?? null) : null;
    }
}
