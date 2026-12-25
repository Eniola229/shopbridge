<?php

namespace App\Services\Channels;

use App\Models\ChannelConnection;
use App\Models\Conversation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * X direct messages through the unencrypted /2/dm_* endpoints. Chats that X has moved to
 * end-to-end encrypted X Chat do not appear here. external_id is the X user ID.
 */
class X extends Driver
{
    private const API = 'https://api.x.com/2';

    public function send(ChannelConnection $c, Conversation $to, array $message, bool $humanAgent = false): string
    {
        // X allows 15 sends in 15 minutes per account.
        if (RateLimiter::tooManyAttempts($key = 'x-send:'.$c->id, 15)) {
            throw new ChannelException('X allows 15 messages in 15 minutes. Try again shortly.');
        }
        RateLimiter::hit($key, 900);
        $token = $this->token($c);
        $body = array_filter(['text' => $message['text'] ?? null]);
        if ($message['type'] === 'image') {
            $media = $this->ok($this->http($token)->post(self::API.'/media/upload', ['media' => base64_encode(($message['body'])()), 'media_category' => 'dm_image']));
            $body['attachments'] = [['media_id' => (string) ($media['data']['id'] ?? throw new ChannelException('X did not accept the picture.'))]];
        }
        $data = $this->ok($this->http($token)->post(self::API.'/dm_conversations/with/'.$to->contact_id.'/messages', $body));

        return (string) ($data['data']['dm_event_id'] ?? throw new ChannelException('X did not return a message ID.'));
    }

    public function attachments(): array
    {
        return ['image/jpeg' => 5 * self::MB, 'image/png' => 5 * self::MB, 'image/webp' => 5 * self::MB];
    }

    public function textLimit(): int
    {
        return 10000;
    }

    public function windowHours(): ?int
    {
        return null;
    }

    public function download(ChannelConnection $c, array $ref): string
    {
        return $this->fetch((string) ($ref['url'] ?? ''), $this->token($c));
    }

    public function authorizeUrl(string $redirect, string $state, string $verifier): string
    {
        return 'https://x.com/i/oauth2/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => config('channels.x.client_id'), 'redirect_uri' => $redirect, 'state' => $state,
            'scope' => 'dm.read dm.write tweet.read users.read media.write offline.access',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ]);
    }

    private function tokenRequest(array $data): array
    {
        return $this->ok($this->http()->asForm()->withBasicAuth((string) config('channels.x.client_id'), (string) config('channels.x.client_secret'))
            ->post(self::API.'/oauth2/token', $data + ['client_id' => config('channels.x.client_id')]));
    }

    /** @return array{id: string, name: string, token: string, refresh: ?string, expires: int} */
    public function connect(string $code, string $redirect, string $verifier): array
    {
        $t = $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect, 'code_verifier' => $verifier]);
        $me = $this->ok($this->http($t['access_token'] ?? '')->get(self::API.'/users/me'))['data'] ?? [];

        return ['id' => (string) ($me['id'] ?? throw new ChannelException('X did not say which account this is.')), 'name' => '@'.($me['username'] ?? 'account'),
            'token' => (string) $t['access_token'], 'refresh' => $t['refresh_token'] ?? null, 'expires' => (int) ($t['expires_in'] ?? 7200)];
    }

    /** Access tokens last two hours. X replaces the refresh token each time, so only one caller may renew. */
    public function token(ChannelConnection $c): string
    {
        if (! $c->token_expires_at || $c->token_expires_at->gt(now()->addMinutes(2))) {
            return (string) $c->access_token;
        }

        return Cache::lock('x-token:'.$c->id, 30)->block(10, function () use ($c) {
            $c->refresh();
            if ($c->token_expires_at->gt(now()->addMinutes(2))) {
                return (string) $c->access_token;
            }
            $t = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $c->refresh_token]);
            $c->update(['access_token' => $t['access_token'], 'refresh_token' => $t['refresh_token'] ?? $c->refresh_token, 'token_expires_at' => now()->addSeconds((int) ($t['expires_in'] ?? 7200))]);

            return (string) $t['access_token'];
        });
    }

    /** One page of recent direct messages, newest first. */
    public function events(ChannelConnection $c, int $max = 20, ?string $page = null): array
    {
        return $this->ok($this->http($this->token($c))->get(self::API.'/dm_events', array_filter([
            'event_types' => 'MessageCreate', 'max_results' => $max, 'pagination_token' => $page,
            'dm_event.fields' => 'id,text,created_at,sender_id,dm_conversation_id,attachments',
            'expansions' => 'sender_id,attachments.media_keys', 'user.fields' => 'name,username', 'media.fields' => 'url,type',
        ])));
    }
}
