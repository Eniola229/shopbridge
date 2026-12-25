<?php

namespace App\Services\Channels;

use App\Models\ChannelConnection;
use App\Models\Conversation;

/** WhatsApp Cloud API. external_id is the business phone number ID. */
class WhatsApp extends Driver
{
    public function send(ChannelConnection $c, Conversation $to, array $message, bool $humanAgent = false): string
    {
        // A customer who hides their number is addressed by business-scoped user ID instead.
        $body = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual']
            + ($to->contact_phone ? ['to' => $to->contact_phone] : ['recipient' => $to->contact_alt_id ?: $to->contact_id]);
        $type = ['text' => 'text', 'image' => 'image', 'video' => 'video', 'file' => 'document'][$message['type']] ?? null;
        if (! $type) {
            throw new ChannelException('WhatsApp cannot send that kind of file from here.');
        }
        $body['type'] = $type;
        $body[$type] = $type === 'text'
            ? ['body' => $message['text'], 'preview_url' => true]
            : array_filter(['link' => $message['url'], 'caption' => $message['text'] ?? null, 'filename' => $type === 'document' ? ($message['name'] ?? 'document.pdf') : null]);

        $data = $this->ok($this->http($c->access_token)->post($this->graph($c->external_id.'/messages'), $body));

        return (string) ($data['messages'][0]['id'] ?? throw new ChannelException('WhatsApp did not return a message ID.'));
    }

    public function attachments(): array
    {
        return ['image/jpeg' => 5 * self::MB, 'image/png' => 5 * self::MB, 'image/webp' => 5 * self::MB, 'video/mp4' => 16 * self::MB, 'application/pdf' => 25 * self::MB];
    }

    public function textLimit(): int
    {
        return 4096;
    }

    public function windowHours(): ?int
    {
        return 24;
    }

    public function download(ChannelConnection $c, array $ref): string
    {
        $data = $this->ok($this->http($c->access_token)->get($this->graph((string) ($ref['id'] ?? ''))));

        return $this->fetch((string) ($data['url'] ?? ''), $c->access_token);
    }

    /** Reads the number's details; this is the real connection test. */
    public function verify(string $phoneId, string $token): array
    {
        return $this->ok($this->http($token)->get($this->graph($phoneId), ['fields' => 'display_phone_number,verified_name']));
    }

    /** Points the account's webhooks at our app. */
    public function subscribe(string $wabaId, string $token): void
    {
        $this->ok($this->http($token)->post($this->graph($wabaId.'/subscribed_apps')));
    }

    public function register(string $phoneId, string $token, string $pin): void
    {
        $this->ok($this->http($token)->post($this->graph($phoneId.'/register'), ['messaging_product' => 'whatsapp', 'pin' => $pin]));
    }

    /** Swaps the Embedded Signup code (valid for seconds) for the business token. */
    public function exchange(string $code): string
    {
        $data = $this->ok($this->http()->get($this->graph('oauth/access_token'), [
            'client_id' => config('channels.meta.app_id'), 'client_secret' => config('channels.meta.app_secret'), 'code' => $code,
        ]));

        return (string) ($data['access_token'] ?? throw new ChannelException('Meta did not return a token.'));
    }
}
