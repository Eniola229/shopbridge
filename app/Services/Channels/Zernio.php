<?php

namespace App\Services\Channels;

use App\Models\ChannelConnection;
use App\Models\Conversation;

/** The one driver for all four platforms. external_id on a connection is the Zernio account ID. */
class Zernio extends Driver
{
    private string $channel = 'whatsapp';

    public function __construct(private ZernioClient $client)
    {
    }

    public function for(string $channel): static
    {
        $this->channel = $channel;

        return $this;
    }

    public function send(ChannelConnection $c, Conversation $to, array $message, bool $humanAgent = false): string
    {
        // The account ID is sent too, so Zernio refuses a conversation that belongs to another account.
        $body = ['accountId' => $c->external_id];
        $template = $message['template'] ?? null;
        if ($to->zernio_conversation_id) {
            $body['conversationId'] = $to->zernio_conversation_id;
        } elseif ($template && $to->contact_phone) {
            $body['to'] = '+'.ltrim($to->contact_phone, '+');
        } else {
            throw new ChannelException('This chat is from the old connection. You can reply after the customer sends a new message.');
        }
        if ($template) {
            $body['template'] = ['name' => $template['name'], 'language' => $template['language']]
                + ($template['components'] ? ['components' => $template['components']] : []);
        } elseif (($message['text'] ?? null) !== null && $message['text'] !== '') {
            $body['message'] = $message['text'];
        }
        if ($message['type'] !== 'text') {
            $body['attachmentUrl'] = $message['url'];
            $body['attachmentType'] = $message['type'];
            if ($message['type'] === 'file' && ! empty($message['name'])) {
                $body['attachmentName'] = $message['name'];
            }
        }
        if ($humanAgent) {
            $body += ['messagingType' => 'MESSAGE_TAG', 'messageTag' => 'HUMAN_AGENT'];
        }
        // Same message and body gives the same key, so an unclear failure cannot send it twice.
        $key = ($message['key'] ?? $to->id).'-'.substr(sha1(json_encode($body)), 0, 12);
        $sent = $this->client->call('post', '/messages', $body, $key);

        if (! $to->zernio_conversation_id && ! empty($sent['conversationId'])) {
            $to->update(['zernio_conversation_id' => $sent['conversationId']]);
        }

        return (string) ($sent['messageId'] ?? 'zernio:'.$key);
    }

    public function attachments(): array
    {
        $mb = self::MB;

        return match ($this->channel) {
            'whatsapp' => ['image/jpeg' => 5 * $mb, 'image/png' => 5 * $mb, 'image/webp' => 5 * $mb, 'video/mp4' => 16 * $mb, 'application/pdf' => 25 * $mb],
            'x' => ['image/jpeg' => 5 * $mb, 'image/png' => 5 * $mb, 'image/webp' => 5 * $mb],
            default => ['image/jpeg' => 8 * $mb, 'image/png' => 8 * $mb, 'video/mp4' => 25 * $mb, 'application/pdf' => 25 * $mb],
        };
    }

    public function textLimit(): int
    {
        return ['whatsapp' => 4096, 'instagram' => 1000, 'messenger' => 2000, 'x' => 10000][$this->channel];
    }

    public function windowHours(): ?int
    {
        return $this->channel === 'x' ? null : 24;
    }

    public function download(ChannelConnection $c, array $ref): string
    {
        return $this->fetch((string) ($ref['url'] ?? ''), (string) config('channels.zernio.api_key'));
    }

    /** The API key goes to Zernio's own hosts only, never to a platform CDN, even after a redirect. */
    protected function tokenFor(string $url, ?string $token): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host === 'zernio.com' || str_ends_with($host, '.zernio.com') ? $token : null;
    }

    public function disconnect(ChannelConnection $c): void
    {
        $this->client->disconnect($c->external_id);
    }
}
