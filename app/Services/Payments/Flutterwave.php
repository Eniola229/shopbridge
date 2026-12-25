<?php

namespace App\Services\Payments;

use App\Contracts\PaymentProvider;
use App\Models\Connection;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Flutterwave v3. */
class Flutterwave implements PaymentProvider
{
    private function api(Connection $c)
    {
        return Http::withToken($c->secret)->baseUrl('https://api.flutterwave.com/v3')->acceptJson()->timeout(20);
    }

    public function start(Connection $c, Payment $p, string $email, string $name, string $returnUrl): array
    {
        $r = $this->api($c)->post('/payments', ['tx_ref' => $p->reference, 'amount' => Money::decimal($p->amount_minor), 'currency' => $p->currency, 'redirect_url' => $returnUrl, 'customer' => ['email' => $email, 'name' => $name]]);

        return ['url' => $r->json('data.link') ?? throw new RuntimeException('Flutterwave refused the payment (HTTP '.$r->status().').'), 'ref' => null];
    }

    public function verify(Connection $c, Payment $p): ?array
    {
        $r = $this->api($c)->get('/transactions/verify_by_reference', ['tx_ref' => $p->reference]);

        return $r->json('data.status') === 'successful' ? ['amount_minor' => Money::minor($r->json('data.amount')), 'currency' => (string) $r->json('data.currency')] : null;
    }

    /** v3 sends the secret hash itself; the payment is still confirmed with the API afterwards. */
    public function signed(Connection $c, Request $request): bool
    {
        return $c->webhook_secret && hash_equals($c->webhook_secret, (string) $request->header('verif-hash'));
    }

    public function reference(array $body): ?string
    {
        return $body['data']['tx_ref'] ?? null;
    }
}
