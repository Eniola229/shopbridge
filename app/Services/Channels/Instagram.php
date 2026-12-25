<?php

namespace App\Services\Channels;

use App\Models\ChannelConnection;
use App\Models\Conversation;

/** Instagram API with Instagram Login. external_id is the professional account ID. */
class Instagram extends Driver
{
    private const HOST = 'graph.instagram.com';

    public function send(ChannelConnection $c, Conversation $to, array $message, bool $humanAgent = false): string
    {
        $body = ['recipient' => ['id' => $to->contact_id]] + ($humanAgent ? ['tag' => 'HUMAN_AGENT'] : []);
        $body['message'] = $message['type'] === 'text'
            ? ['text' => $message['text']]
            : ['attachment' => ['type' => $message['type'], 'payload' => ['url' => $message['url']]]];
        $data = $this->ok($this->http($c->access_token)->post($this->graph($c->external_id.'/messages', self::HOST), $body));

        return (string) ($data['message_id'] ?? throw new ChannelException('Instagram did not return a message ID.'));
    }

    public function attachments(): array
    {
        return ['image/jpeg' => 8 * self::MB, 'image/png' => 8 * self::MB, 'video/mp4' => 25 * self::MB, 'application/pdf' => 25 * self::MB];
    }

    public function textLimit(): int
    {
        return 1000;
    }

    public function windowHours(): ?int
    {
        return 24;
    }

    public function download(ChannelConnection $c, array $ref): string
    {
        return $this->fetch((string) ($ref['url'] ?? ''));
    }

    public function contactName(ChannelConnection $c, string $contactId): ?string
    {
        $data = (array) $this->http($c->access_token)->get($this->graph($contactId, self::HOST), ['fields' => 'name,username'])->json();

        return ($data['name'] ?? null) ?: ($data['username'] ?? null);
    }

    public function authorizeUrl(string $redirect, string $state): string
    {
        return 'https://www.instagram.com/oauth/authorize?'.http_build_query([
            'client_id' => config('channels.instagram.app_id'), 'redirect_uri' => $redirect, 'state' => $state,
            'response_type' => 'code', 'scope' => 'instagram_business_basic,instagram_business_manage_messages',
        ]);
    }

    /** @return array{id: string, name: string, token: string, expires: int} */
    public function connect(string $code, string $redirect): array
    {
        $secret = config('channels.instagram.app_secret');
        $short = $this->ok($this->http()->asForm()->post('https://api.instagram.com/oauth/access_token', [
            'client_id' => config('channels.instagram.app_id'), 'client_secret' => $secret,
            'grant_type' => 'authorization_code', 'redirect_uri' => $redirect, 'code' => $code,
        ]));
        $token = $short['access_token'] ?? $short['data'][0]['access_token'] ?? '';
        $long = $this->ok($this->http()->get('https://'.self::HOST.'/access_token', ['grant_type' => 'ig_exchange_token', 'client_secret' => $secret, 'access_token' => $token]));
        $me = $this->ok($this->http($long['access_token'] ?? '')->get($this->graph('me', self::HOST), ['fields' => 'user_id,username']));
        $me = $me['data'][0] ?? $me;

        return ['id' => (string) ($me['user_id'] ?? throw new ChannelException('Instagram did not say which account this is.')),
            'name' => '@'.($me['username'] ?? 'account'), 'token' => (string) $long['access_token'], 'expires' => (int) ($long['expires_in'] ?? 5184000)];
    }

    public function subscribe(string $accountId, string $token): void
    {
        $this->ok($this->http($token)->post($this->graph($accountId.'/subscribed_apps', self::HOST).'?subscribed_fields=messages'));
    }

    public function disconnect(ChannelConnection $c): void
    {
        $this->http($c->access_token)->delete($this->graph($c->external_id.'/subscribed_apps', self::HOST));
    }

    /** Long-lived tokens last 60 days and can be renewed while still valid. */
    public function refresh(ChannelConnection $c): void
    {
        $data = $this->ok($this->http()->get('https://'.self::HOST.'/refresh_access_token', ['grant_type' => 'ig_refresh_token', 'access_token' => $c->access_token]));
        $c->update(['access_token' => $data['access_token'], 'token_expires_at' => now()->addSeconds((int) ($data['expires_in'] ?? 5184000))]);
    }
}
