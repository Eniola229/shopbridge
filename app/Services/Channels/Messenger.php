<?php

namespace App\Services\Channels;

use App\Models\ChannelConnection;
use App\Models\Conversation;

/** Messenger Platform. external_id is the Page ID; the token is that Page's token. */
class Messenger extends Driver
{
    private const SCOPES = 'pages_show_list,pages_messaging,pages_manage_metadata';

    public function send(ChannelConnection $c, Conversation $to, array $message, bool $humanAgent = false): string
    {
        $body = ['recipient' => ['id' => $to->contact_id], 'messaging_type' => $humanAgent ? 'MESSAGE_TAG' : 'RESPONSE']
            + ($humanAgent ? ['tag' => 'HUMAN_AGENT'] : []);
        $body['message'] = $message['type'] === 'text'
            ? ['text' => $message['text']]
            : ['attachment' => ['type' => $message['type'], 'payload' => ['url' => $message['url']]]];
        $data = $this->ok($this->http($c->access_token)->post($this->graph($c->external_id.'/messages'), $body));

        return (string) ($data['message_id'] ?? throw new ChannelException('Messenger did not return a message ID.'));
    }

    public function attachments(): array
    {
        return ['image/jpeg' => 8 * self::MB, 'image/png' => 8 * self::MB, 'video/mp4' => 25 * self::MB, 'application/pdf' => 25 * self::MB];
    }

    public function textLimit(): int
    {
        return 2000;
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
        $data = (array) $this->http($c->access_token)->get($this->graph($contactId), ['fields' => 'first_name,last_name'])->json();

        return trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')) ?: null;
    }

    public function disconnect(ChannelConnection $c): void
    {
        $this->http($c->access_token)->delete($this->graph($c->external_id.'/subscribed_apps'));
    }

    public function authorizeUrl(string $redirect, string $state): string
    {
        $config = config('channels.meta.messenger_config_id');

        return 'https://www.facebook.com/'.config('channels.meta.version').'/dialog/oauth?'.http_build_query([
            'client_id' => config('channels.meta.app_id'), 'redirect_uri' => $redirect, 'state' => $state, 'response_type' => 'code',
        ] + ($config ? ['config_id' => $config] : ['scope' => self::SCOPES]));
    }

    /** @return list<array{id: string, name: string, access_token: string}> the Pages the person manages */
    public function pages(string $code, string $redirect): array
    {
        $app = ['client_id' => config('channels.meta.app_id'), 'client_secret' => config('channels.meta.app_secret')];
        $short = $this->ok($this->http()->get($this->graph('oauth/access_token'), $app + ['redirect_uri' => $redirect, 'code' => $code]));
        // Page tokens taken from a long-lived user token do not expire after an hour.
        $long = $this->ok($this->http()->get($this->graph('oauth/access_token'), $app + ['grant_type' => 'fb_exchange_token', 'fb_exchange_token' => $short['access_token'] ?? '']));
        $pages = $this->ok($this->http($long['access_token'] ?? '')->get($this->graph('me/accounts'), ['fields' => 'id,name,access_token', 'limit' => 50]));

        return array_values(array_filter($pages['data'] ?? [], fn ($p) => ! empty($p['id']) && ! empty($p['access_token'])));
    }

    public function subscribe(string $pageId, string $token): void
    {
        $this->ok($this->http($token)->post($this->graph($pageId.'/subscribed_apps').'?subscribed_fields=messages,message_deliveries,message_reads,message_echoes'));
    }
}
