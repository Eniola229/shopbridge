<?php

namespace App\Services\Tracking;

use App\Jobs\SendTrackingEvent;
use App\Models\Setting;
use App\Models\User;
use App\Support\Consent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One place for ad and analytics events. Nothing is sent without cookie consent,
 * and a tracking problem never stops a sign-up or a payment.
 */
class Tracking
{
    private const NEEDS = [
        'meta' => ['pixel_id'], 'tiktok' => ['pixel_id'], 'x' => ['pixel_id'], 'ga4' => ['measurement_id'], 'google_ads' => ['id'],
    ];

    /** What the server also needs before it can send. Google Ads is browser only. */
    private const SERVER = [
        'meta' => ['token'], 'tiktok' => ['token'], 'x' => ['consumer_key', 'consumer_secret', 'access_token', 'token_secret'], 'ga4' => ['api_secret'],
    ];

    public static function configured(string $service): bool
    {
        return self::filled($service, self::NEEDS[$service]);
    }

    public static function serverReady(string $service): bool
    {
        return isset(self::SERVER[$service]) && self::configured($service) && self::filled($service, self::SERVER[$service]);
    }

    private static function filled(string $service, array $keys): bool
    {
        foreach ($keys as $key) {
            if (! config("tracking.$service.$key")) {
                return false;
            }
        }

        return true;
    }

    public static function enabled(string $service, ?string $event = null): bool
    {
        $s = Setting::json('tracking.switches')[$service] ?? [];

        return ($s['on'] ?? true) && ($event === null || ($s['events'][$event] ?? true)) && self::configured($service);
    }

    /**
     * Records a conversion. $eventId makes it safe to call twice. $browser false = server only (renewals).
     */
    public static function event(string $name, ?User $user, array $data = [], ?string $eventId = null, bool $browser = true): void
    {
        rescue(function () use ($name, $user, $data, $eventId, $browser) {
            // In a web request the visitor's cookie decides; in a webhook job, what they last chose.
            $web = ! app()->runningInConsole() && request()->route() && ! request()->is('webhooks/*');
            $choice = $web ? Consent::read() : null;
            $marketing = $choice['marketing'] ?? (bool) $user?->tracking_consent;
            $analytics = $choice['analytics'] ?? (bool) $user?->tracking_consent;
            if (! $marketing && ! $analytics) {
                return;
            }
            $eventId ??= (string) Str::uuid();
            $identity = $web ? self::identity($user) : (json_decode((string) $user?->tracking_data, true) ?: []);
            $email = strtolower(trim((string) ($data['email'] ?? $user?->email)));
            unset($data['email']);

            $payload = ['name' => $name, 'event_id' => $eventId, 'time' => now()->timestamp, 'url' => $web ? request()->url() : url('/'),
                'email' => $email !== '' ? hash('sha256', $email) : null, 'external_id' => $user ? hash('sha256', $user->id) : null,
                'user_id' => $user?->id, 'data' => $data] + $identity;

            $id = (string) Str::orderedUuid();
            $new = DB::table('tracking_events')->insertOrIgnore(['id' => $id, 'event_id' => $eventId, 'name' => $name, 'user_id' => $user?->id,
                'payload' => json_encode($payload), 'browser_pending' => $browser && $user !== null, 'created_at' => now(), 'updated_at' => now()]);
            if (! $new) {
                return;
            }
            if ($browser && ! $user && $web) {
                session()->push('tracking_browser', ['name' => $name, 'event_id' => $eventId, 'data' => $data]);
            }
            foreach (array_keys(self::SERVER) as $service) {
                $allowed = $service === 'ga4' ? $analytics : $marketing;
                // Google Analytics does not merge a browser and server copy, so it gets one or the other.
                if (! $allowed || ($service === 'ga4' && $web && $browser) || ! self::enabled($service, $name) || ! self::serverReady($service)
                    || ($service === 'x' && ! config("tracking.events.$name.x"))) {
                    continue;
                }
                $delivery = (string) Str::orderedUuid();
                DB::table('tracking_deliveries')->insert(['id' => $delivery, 'tracking_event_id' => $id, 'service' => $service,
                    'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                SendTrackingEvent::dispatch($delivery)->afterCommit();
            }
        });
    }

    /** Ids the ad platforms use to match a visit, read from this browser and kept for later payments. */
    public static function identity(?User $user): array
    {
        $cookie = fn (string $name) => is_string($v = request()->cookie($name)) && strlen($v) < 300 ? $v : null;
        $fbclid = request()->query('fbclid');
        $ga = $cookie('_ga');
        $seen = array_filter([
            'ip' => request()->ip(), 'user_agent' => substr((string) request()->userAgent(), 0, 300),
            'fbp' => $cookie('_fbp'), 'fbc' => $cookie('_fbc') ?? (is_string($fbclid) ? 'fb.1.'.(now()->timestamp * 1000).'.'.$fbclid : null),
            'ttp' => $cookie('_ttp'), 'ttclid' => $cookie('pz_ttclid'), 'twclid' => $cookie('pz_twclid'),
            'ga_client' => $ga && preg_match('/(\d+\.\d+)$/', $ga, $m) ? $m[1] : null,
        ]);
        if (! $user) {
            return $seen;
        }
        $all = $seen + (json_decode((string) $user->tracking_data, true) ?: []);
        $user->forceFill(['tracking_data' => json_encode($all)])->saveQuietly();

        return $all;
    }

    /** Everything the page needs to load the tags, or null when nothing may load. */
    public static function browser(): ?array
    {
        $request = request();
        // Never on pages whose address carries a private token, or while an admin views as a user.
        if ($request->routeIs('password.*', 'team.invite.*', 'unsubscribe.*', 'downloads.*', 'pay.*') || session('impersonator')) {
            return null;
        }
        $choice = Consent::read();
        $on = [];
        foreach (array_keys(config('tracking.services')) as $service) {
            $ok = $service === 'ga4' ? ($choice['analytics'] ?? false) : ($choice['marketing'] ?? false);
            if ($ok && self::enabled($service)) {
                $on[] = $service;
            }
        }
        if (! $on) {
            return null;
        }

        $events = [];
        if ($request->routeIs('pricing', 'features', 'feature')) {
            $events[] = ['name' => 'view_content', 'event_id' => (string) Str::uuid(), 'data' => []];
        }
        $events = array_merge($events, session()->pull('tracking_browser', []));
        if ($user = auth('web')->user()) {
            $pending = DB::table('tracking_events')->where('user_id', $user->id)->where('browser_pending', true)->where('created_at', '>=', now()->subDays(7))->limit(10)->get();
            foreach ($pending as $row) {
                if (DB::table('tracking_events')->where('id', $row->id)->where('browser_pending', true)->update(['browser_pending' => false])) {
                    $p = json_decode($row->payload, true);
                    $events[] = ['name' => $row->name, 'event_id' => $row->event_id, 'data' => $p['data'] ?? []];
                }
            }
        }

        $calls = [];
        $pageId = (string) Str::uuid();
        foreach (array_merge([['name' => 'page_view', 'event_id' => $pageId, 'data' => []]], $events) as $e) {
            $map = config('tracking.events.'.$e['name']);
            $money = isset($e['data']['value']) ? ['value' => $e['data']['value'], 'currency' => $e['data']['currency'] ?? 'USD'] : [];
            foreach ($on as $service) {
                if (! $map || ! self::enabled($service, $e['name'])) {
                    continue;
                }
                $name = $map[$service];
                $calls[] = match (true) {
                    // Page views are sent by the X and Google tags themselves.
                    $e['name'] === 'page_view' && $service === 'meta' => ['fbq', 'track', 'PageView', (object) [], ['eventID' => $e['event_id']]],
                    $e['name'] === 'page_view' && $service === 'tiktok' => ['ttq.page'],
                    $e['name'] === 'page_view' => null,
                    $service === 'meta' => ['fbq', 'track', $name, (object) $money, ['eventID' => $e['event_id']]],
                    $service === 'tiktok' => ['ttq.track', $name, (object) $money, ['event_id' => $e['event_id']]],
                    $service === 'x' && (bool) $name => ['twq', 'event', $name, (object) ($money + ['conversion_id' => $e['event_id']])],
                    $service === 'ga4' => ['gtag', 'event', $name, (object) ($money + ['transaction_id' => $e['event_id'], 'send_to' => config('tracking.ga4.measurement_id')])],
                    $service === 'google_ads' && (bool) $name => ['gtag', 'event', 'conversion', (object) ($money + ['transaction_id' => $e['event_id'], 'send_to' => config('tracking.google_ads.id').'/'.$name])],
                    default => null,
                };
            }
        }

        return ['on' => $on, 'calls' => array_values(array_filter($calls))];
    }
}
