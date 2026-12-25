<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Shopbridge's own Bachs account. Endpoints as documented at docs.bachs.io. */
class BachsClient
{
    public function configured(): bool
    {
        return config('billing.bachs.secret_key') && config('billing.bachs.webhook_secrets');
    }

    /** The key decides the server, so a live key can never be sent to the sandbox or the reverse. */
    public function baseUrl(): string
    {
        return str_starts_with((string) config('billing.bachs.secret_key'), 'sk_live_') ? 'https://api.bachs.io' : 'https://sandbox-api.bachs.io';
    }

    public function createProduct(array $payload, string $key): string
    {
        $r = $this->send('post', '/v1/products', $payload, 'product-'.$key);

        return (string) ($r['id'] ?? $r['product_id'] ?? throw new RuntimeException('Bachs returned no product id.'));
    }

    public function createCheckout(array $payload, string $key): array
    {
        return $this->send('post', '/v1/checkout-sessions', $payload, $key);
    }

    public function changeProduct(string $subscriptionId, string $productId, string $proration): void
    {
        $this->send('patch', '/v1/subscriptions/'.rawurlencode($subscriptionId), ['product_id' => $productId, 'proration_behavior' => $proration], 'change-'.sha1($subscriptionId.$productId.now()->format('YmdHi')));
    }

    public function getPayment(string $chargeId): array
    {
        return $this->send('get', '/v1/payments/'.rawurlencode($chargeId));
    }

    public function getSubscription(string $id): array
    {
        return $this->send('get', '/v1/subscriptions/'.rawurlencode($id));
    }

    public function cancelNow(string $id): void
    {
        $this->send('delete', '/v1/subscriptions/'.rawurlencode($id), ['cancel_at_period_end' => false, 'reason' => 'Payment refunded']);
    }

    public function portalUrl(string $customerId): string
    {
        return (string) ($this->send('post', '/v1/customers/'.rawurlencode($customerId).'/portal-sessions')['url'] ?? throw new RuntimeException('Bachs returned no portal link.'));
    }

    private function send(string $method, string $path, array $data = [], ?string $idempotency = null): array
    {
        $request = Http::withToken((string) config('billing.bachs.secret_key'))->baseUrl($this->baseUrl())->acceptJson()->timeout(20);
        // The same operation always carries the same key, so a retry cannot run twice.
        if ($idempotency) {
            $request = $request->withHeaders(['Idempotency-Key' => $idempotency]);
        }
        $response = match ($method) {
            'get' => $request->get($path),
            'post' => $request->post($path, $data ?: (object) []),
            'patch' => $request->patch($path, $data),
            'delete' => $request->send('DELETE', $path, ['json' => $data]),
        };
        if ($response->failed()) {
            throw new RuntimeException('Bachs refused the request (HTTP '.$response->status().', '.$response->json('error_code').').');
        }

        return $response->json() ?? [];
    }
}
