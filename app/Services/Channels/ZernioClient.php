<?php

namespace App\Services\Channels;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Zernio API v2 (docs.zernio.com). One server-side key reaches every profile, so callers must check ownership. */
class ZernioClient
{
    public const PLATFORMS = ['whatsapp' => 'whatsapp', 'instagram' => 'instagram', 'messenger' => 'facebook', 'x' => 'twitter'];

    public static function configured(): bool
    {
        return (bool) config('channels.zernio.api_key') && (bool) config('channels.zernio.webhook_secret');
    }

    public function call(string $method, string $path, array $data = [], ?string $idempotencyKey = null): array
    {
        if (! config('channels.zernio.api_key')) {
            throw new ChannelException('Messaging is not set up yet (ZERNIO_API_KEY is missing).');
        }
        $http = Http::timeout(30)->acceptJson()->withToken((string) config('channels.zernio.api_key'))
            ->withOptions(['allow_redirects' => false]);
        if ($method !== 'get') {
            $http = $http->withHeaders(['Idempotency-Key' => $idempotencyKey ?? (string) Str::uuid()]);
        }
        try {
            $r = $http->{$method}(rtrim((string) config('channels.zernio.base_url'), '/').$path, $data ?: []);
        } catch (ConnectionException $e) {
            throw new ChannelException('The messaging service could not be reached. Try again.');
        }
        if ($r->successful()) {
            return (array) $r->json();
        }
        $why = mb_substr((string) ($r->json('error.message') ?? 'Request refused (HTTP '.$r->status().').'), 0, 450);
        if ($r->status() === 429) {
            throw new RateLimited($why, max(5, min(900, (int) ($r->header('Retry-After') ?: 30))));
        }

        throw new ZernioError($why, $r->status(), (string) $r->json('error.code'), (array) $r->json('error.details'));
    }

    /** The business's Zernio profile, created once. */
    public function profile(string $businessId): string
    {
        return Cache::lock('zernio-profile:'.$businessId, 30)->block(10, function () use ($businessId) {
            $b = DB::table('businesses')->where('id', $businessId)->first(['name', 'zernio_profile_id']);
            if ($b->zernio_profile_id) {
                return $b->zernio_profile_id;
            }
            try {
                // Profile names must be unique at Zernio, so the ID is part of the name.
                $id = (string) ($this->call('post', '/profiles', [
                    'name' => Str::limit($b->name, 60, '').' '.substr($businessId, -8), 'externalId' => $businessId,
                ])['id'] ?? '');
            } catch (ZernioError $e) {
                if ($e->errorCode !== 'profile_external_id_conflict') {
                    throw $e;
                }
                $id = (string) ($e->details['existingProfileId'] ?? '');
            }
            if ($id === '') {
                throw new ChannelException('The messaging profile could not be created.');
            }
            DB::table('businesses')->where('id', $businessId)->update(['zernio_profile_id' => $id]);

            return $id;
        });
    }

    /** @return array{id: string, authUrl: string} */
    public function connect(string $profileId, string $channel, string $redirect): array
    {
        $body = ['platform' => self::PLATFORMS[$channel], 'profileId' => $profileId, 'redirectUrl' => $redirect];
        if ($channel === 'whatsapp') {
            $body['signup'] = 'hosted';
        } elseif ($channel === 'messenger') {
            // Zernio shows its own Page picker; one Page per business.
            $body += ['hostedSelection' => true, 'singleSelection' => true];
        }

        return $this->call('post', '/connections', $body);
    }

    public function connection(string $id): array
    {
        return $this->call('get', '/connections/'.rawurlencode($id));
    }

    /** Accounts inside one business's profile: the ownership check. */
    public function accounts(string $profileId): array
    {
        return $this->call('get', '/accounts', ['profileId' => $profileId])['data'] ?? [];
    }

    public function health(string $profileId): array
    {
        return $this->call('get', '/account-health', ['profileId' => $profileId])['data'] ?? [];
    }

    /** Stops Zernio billing for the account. An account that is already gone counts as done. */
    public function disconnect(string $accountId): void
    {
        try {
            $this->call('delete', '/accounts/'.rawurlencode($accountId));
        } catch (ZernioError $e) {
            if ($e->status !== 404) {
                throw $e;
            }
        }
    }

    /** Current billing period in US dollars: for the workspace, or one profile's share. Null if unavailable. */
    public function spend(?string $profileId = null): ?float
    {
        return Cache::remember('zernio:spend:'.($profileId ?? 'all'), 900, fn () => rescue(function () use ($profileId) {
            $data = $this->call('get', '/usage/spend', ['period' => 'current', 'granularity' => 'total'] + ($profileId ? ['profileId' => $profileId] : []));

            return ($data['supported'] ?? false) ? (float) array_sum(array_filter((array) ($data['totals'] ?? []), 'is_numeric')) : null;
        }, null, false));
    }
}
