<?php

namespace App\Services\Payments;

use App\Contracts\PaymentProvider;
use App\Models\Connection;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** The merchant's own Bachs account, charging a raw amount. */
class Bachs implements PaymentProvider
{
    private function api(Connection $c)
    {
        return Http::withToken($c->secret)->baseUrl(str_starts_with($c->secret, 'sk_live_') ? 'https://api.bachs.io' : 'https://sandbox-api.bachs.io')->acceptJson()->timeout(20);
    }

    public function start(Connection $c, Payment $p, string $email, string $name, string $returnUrl): array
    {
        $r = $this->api($c)->withHeaders(['Idempotency-Key' => $p->reference])->post('/v1/checkout-sessions', [
            'pricing' => ['currency' => $p->currency, 'amount' => Money::decimal($p->amount_minor)],
            'customer' => ['email' => $email, 'name' => $name], 'success_url' => $returnUrl, 'cancel_url' => $returnUrl, 'reference' => $p->reference,
        ]);

        return ['url' => $r->json('checkout_url') ?? throw new RuntimeException('Bachs refused the payment (HTTP '.$r->status().').'), 'ref' => $r->json('checkout_id')];
    }

    public function verify(Connection $c, Payment $p): ?array
    {
        if (! $p->provider_ref) {
            return null;
        }
        $r = $this->api($c)->get('/v1/checkout-sessions/'.rawurlencode($p->provider_ref));

        return $r->json('status') === 'completed' && $r->json('payment_status') !== 'no_payment_required'
            ? ['amount_minor' => Money::minor($r->json('amount')), 'currency' => (string) $r->json('currency')] : null;
    }

    public function signed(Connection $c, Request $request): bool
    {
        $header = (string) $request->header('X-Bachs-Signature-V2');
        if (! $c->webhook_secret || ! preg_match('/t=(\d+)/', $header, $t) || abs(time() - $t[1]) > 300) {
            return false;
        }
        preg_match_all('/v1=([0-9a-f]+)/', $header, $sigs);
        $want = hash_hmac('sha256', $t[1].'.'.$request->getContent(), $c->webhook_secret);

        return (bool) array_filter($sigs[1], fn ($s) => hash_equals($want, $s));
    }

    public function reference(array $body): ?string
    {
        return ($body['type'] ?? '') === 'checkout.completed' ? ($body['data']['reference'] ?? null) : null;
    }
}
