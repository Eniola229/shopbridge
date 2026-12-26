<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** PXXL custom hostnames API: https://docs.pxxl.app/domains/custom-hostnames */
class PxxlHostnames
{
    public static function configured(): bool
    {
        return config('services.pxxl.key') && config('services.pxxl.project');
    }

    /** The address to give out for a store: its live domain, otherwise the Shopbridge link. */
    public static function storeUrl(string $business): string
    {
        $host = DB::table('custom_domains')->where(['business_id' => $business, 'status' => 'active'])->value('hostname');

        if ($host && app(Features::class)->for('custom_domain', PlanLimits::root($business))['enabled']) {
            return 'https://'.$host;
        }
        $base = config('shopbridge.store_domain');

        return $base ? 'https://'.StoreSlug::for($business).'.'.$base : route('shop.show', $business);
    }

    public function add(string $hostname, string $business): array
    {
        return $this->call('post', '', ['hostname' => $hostname, 'metadata' => ['tenantId' => $business]]);
    }

    /** Asks PXXL to check DNS, then reads the current state. */
    public function check(string $id): array
    {
        $checked = $this->call('post', "/$id/verify");

        return $this->call('get', "/$id") + ['reason' => $checked['reason'] ?? null];
    }

    public function remove(string $id): void
    {
        $this->call('delete', "/$id", [], true);
    }

    private function call(string $method, string $path, array $body = [], bool $goneIsFine = false): array
    {
        $url = 'https://server.pxxl.app/api/v3/projects/'.config('services.pxxl.project').'/custom-hostnames'.$path;
        try {
            $r = Http::withToken(config('services.pxxl.key'))->acceptJson()->timeout(20)->send(strtoupper($method), $url, $body ? ['json' => $body] : []);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw ValidationException::withMessages(['hostname' => 'The domain service did not answer. Try again.']);
        }
        if (! $r->successful() && ! ($goneIsFine && $r->status() === 404)) {
            report(new \RuntimeException('PXXL '.$r->status().': '.substr($r->body(), 0, 500)));
            throw ValidationException::withMessages(['hostname' => 'The domain service refused that request. Check the domain, or contact support.']);
        }
        $json = $r->json() ?? [];

        return ($json['customHostname'] ?? []) + $json;
    }
}
