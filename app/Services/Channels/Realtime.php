<?php

namespace App\Services\Channels;

use Illuminate\Support\Facades\Http;

/**
 * Tells open inboxes that something changed, over a Pusher-compatible service (Pusher or Reverb).
 * No message content is sent; the browser then asks our server. Without keys, polling carries on alone.
 */
class Realtime
{
    public static function enabled(): bool
    {
        return config('channels.realtime.app_id') && config('channels.realtime.key') && config('channels.realtime.secret');
    }

    public static function channel(string $businessId): string
    {
        return 'private-inbox.'.$businessId;
    }

    public static function auth(string $socketId, string $channel, string $key, string $secret): string
    {
        return $key.':'.hash_hmac('sha256', $socketId.':'.$channel, $secret);
    }

    public static function query(string $body, string $path, string $key, string $secret, int $time): string
    {
        $query = 'auth_key='.$key.'&auth_timestamp='.$time.'&auth_version=1.0&body_md5='.md5($body);

        return $query.'&auth_signature='.hash_hmac('sha256', "POST\n".$path."\n".$query, $secret);
    }

    public function changed(string $businessId, string $conversationId): void
    {
        if (! self::enabled()) {
            return;
        }
        $c = config('channels.realtime');
        $path = '/apps/'.$c['app_id'].'/events';
        $body = json_encode(['name' => 'changed', 'channel' => self::channel($businessId), 'data' => json_encode(['conversation' => $conversationId])]);
        rescue(fn () => Http::timeout(3)->withBody($body, 'application/json')
            ->post('https://'.$c['api_host'].$path.'?'.self::query($body, $path, $c['key'], $c['secret'], time())));
    }
}
