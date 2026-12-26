<?php

namespace App\Services\Tracking;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Server-side delivery. Each method throws with the service's own answer when it says no. */
class Senders
{
    public function send(string $service, array $p, bool $test = false): void
    {
        match ($service) {
            'meta' => $this->meta($p, $test), 'tiktok' => $this->tiktok($p, $test), 'x' => $this->x($p), 'ga4' => $this->ga4($p, $test),
        };
    }

    private function meta(array $p, bool $test): void
    {
        $c = config('tracking.meta');
        $body = ['access_token' => $c['token'], 'data' => [array_filter([
            'event_name' => config("tracking.events.{$p['name']}.meta"), 'event_time' => $p['time'], 'event_id' => $p['event_id'],
            'action_source' => 'website', 'event_source_url' => $p['url'],
            'user_data' => array_filter(['em' => isset($p['email']) ? [$p['email']] : null, 'external_id' => $p['external_id'] ?? null,
                'client_ip_address' => $p['ip'] ?? null, 'client_user_agent' => $p['user_agent'] ?? null, 'fbp' => $p['fbp'] ?? null, 'fbc' => $p['fbc'] ?? null]),
            'custom_data' => $p['data'] ?? [],
        ])]];
        if ($test) {
            $body['test_event_code'] = $c['test_code'];
        }
        $r = Http::timeout(10)->post("https://graph.facebook.com/{$c['version']}/{$c['pixel_id']}/events", $body);
        if (! $r->successful()) {
            throw new RuntimeException('Meta: '.($r->json('error.message') ?? $r->status()));
        }
    }

    private function tiktok(array $p, bool $test): void
    {
        $c = config('tracking.tiktok');
        $body = ['event_source' => 'web', 'event_source_id' => $c['pixel_id'], 'data' => [[
            'event' => config("tracking.events.{$p['name']}.tiktok"), 'event_time' => $p['time'], 'event_id' => $p['event_id'],
            'user' => array_filter(['email' => $p['email'] ?? null, 'external_id' => $p['external_id'] ?? null, 'ip' => $p['ip'] ?? null,
                'user_agent' => $p['user_agent'] ?? null, 'ttclid' => $p['ttclid'] ?? null, 'ttp' => $p['ttp'] ?? null]),
            'properties' => (object) ($p['data'] ?? []),
            'page' => ['url' => $p['url']],
        ]]];
        if ($test) {
            $body['test_event_code'] = $c['test_code'];
        }
        $r = Http::timeout(10)->withHeaders(['Access-Token' => $c['token']])->post('https://business-api.tiktok.com/open_api/v1.3/event/track/', $body);
        // TikTok answers 200 even on errors: code 0 is the only success.
        if (! $r->successful() || $r->json('code') !== 0) {
            throw new RuntimeException('TikTok: '.($r->json('message') ?? $r->status()));
        }
    }

    private function x(array $p): void
    {
        $c = config('tracking.x');
        $url = 'https://ads-api.x.com/12/measurement/conversions/'.$c['pixel_id'];
        $ids = [];
        foreach (['twclid' => 'twclid', 'email' => 'hashed_email'] as $from => $to) {
            if (! empty($p[$from])) {
                $ids[] = [$to => $p[$from]];
            }
        }
        if (! empty($p['ip']) && ! empty($p['user_agent'])) {
            $ids[] = ['ip_address' => $p['ip'], 'user_agent' => $p['user_agent']];
        }
        if (! $ids) {
            throw new RuntimeException('X: nothing to match this event to.');
        }
        $conversion = ['conversion_time' => gmdate('Y-m-d\TH:i:s.000\Z', $p['time']), 'event_id' => config("tracking.events.{$p['name']}.x"),
            'identifiers' => $ids, 'conversion_id' => $p['event_id']];
        if (isset($p['data']['value'])) {
            $conversion['value'] = number_format((float) $p['data']['value'], 2, '.', '');
        }

        // OAuth 1.0a. A JSON body is not part of the signature.
        $oauth = ['oauth_consumer_key' => $c['consumer_key'], 'oauth_nonce' => bin2hex(random_bytes(16)), 'oauth_signature_method' => 'HMAC-SHA1',
            'oauth_timestamp' => (string) time(), 'oauth_token' => $c['access_token'], 'oauth_version' => '1.0'];
        ksort($oauth);
        $base = 'POST&'.rawurlencode($url).'&'.rawurlencode(http_build_query($oauth, '', '&', PHP_QUERY_RFC3986));
        $oauth['oauth_signature'] = base64_encode(hash_hmac('sha1', $base, rawurlencode($c['consumer_secret']).'&'.rawurlencode($c['token_secret']), true));
        $header = 'OAuth '.implode(', ', array_map(fn ($k, $v) => $k.'="'.rawurlencode($v).'"', array_keys($oauth), $oauth));

        $r = Http::timeout(10)->withHeaders(['Authorization' => $header])->post($url, ['conversions' => [$conversion]]);
        if (! $r->successful()) {
            throw new RuntimeException('X: '.$r->status().' '.substr($r->body(), 0, 200));
        }
    }

    private function ga4(array $p, bool $test): void
    {
        $c = config('tracking.ga4');
        $url = 'https://www.google-analytics.com/'.($test ? 'debug/' : '').'mp/collect?'.http_build_query(['measurement_id' => $c['measurement_id'], 'api_secret' => $c['api_secret']]);
        $params = ($p['data'] ?? []) + ['engagement_time_msec' => 1, 'transaction_id' => $p['event_id']];
        $r = Http::timeout(10)->post($url, array_filter([
            'client_id' => $p['ga_client'] ?? substr(hash('sha256', $p['external_id'] ?? $p['event_id']), 0, 20),
            'user_id' => $p['external_id'] ?? null,
            'events' => [['name' => config("tracking.events.{$p['name']}.ga4"), 'params' => $params]],
        ]));
        if (! $r->successful() || ($test && $r->json('validationMessages'))) {
            throw new RuntimeException('Google Analytics: '.($r->json('validationMessages.0.description') ?? $r->status()));
        }
    }
}
