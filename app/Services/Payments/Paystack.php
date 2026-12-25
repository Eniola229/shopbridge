<?php

namespace App\Services\Payments;

use App\Contracts\PaymentProvider;
use App\Models\Connection;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Paystack implements PaymentProvider
{
    private function api(Connection $c)
    {
        return Http::withToken($c->secret)->baseUrl('https://api.paystack.co')->acceptJson()->timeout(20);
    }

    public function start(Connection $c, Payment $p, string $email, string $name, string $returnUrl): array
    {
        $r = $this->api($c)->post('/transaction/initialize', ['email' => $email, 'amount' => $p->amount_minor, 'currency' => $p->currency, 'reference' => $p->reference, 'callback_url' => $returnUrl]);

        return ['url' => $r->json('data.authorization_url') ?? throw new RuntimeException('Paystack refused the payment (HTTP '.$r->status().').'), 'ref' => null];
    }

    public function verify(Connection $c, Payment $p): ?array
    {
        $r = $this->api($c)->get('/transaction/verify/'.rawurlencode($p->reference));

        return $r->json('data.status') === 'success' ? ['amount_minor' => (int) $r->json('data.amount'), 'currency' => (string) $r->json('data.currency')] : null;
    }

    /** Paystack is moving to a timestamped header with its own secret; the older one is still sent. */
    public function signed(Connection $c, Request $request): bool
    {
        $raw = $request->getContent();
        $new = (string) $request->header('Paystack-Signature');
        if ($c->webhook_secret && preg_match('/t=(\d+)/', $new, $t) && preg_match_all('/v1=[^:,]+:([0-9a-f]+)/', $new, $sigs) && abs(time() - $t[1]) <= 300) {
            $want = hash_hmac('sha256', $t[1].'.'.$raw, $c->webhook_secret);

            return (bool) array_filter($sigs[1], fn ($s) => hash_equals($want, $s));
        }

        return hash_equals(hash_hmac('sha512', $raw, $c->secret), (string) $request->header('X-Paystack-Signature'));
    }

    public function reference(array $body): ?string
    {
        return ($body['event'] ?? '') === 'charge.success' ? ($body['data']['reference'] ?? null) : null;
    }
}
