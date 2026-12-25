<?php

namespace App\Services\Channels;

/** Zernio v2 webhooks: signature check and translation to Ingest's event shape. No database, no network. */
class ZernioEvents
{
    private const CHANNELS = ['whatsapp' => 'whatsapp', 'instagram' => 'instagram', 'facebook' => 'messenger', 'twitter' => 'x'];

    /** Standard Webhooks: HMAC-SHA256 of "id.timestamp.body", base64, keyed with the decoded whsec_ secret. */
    public static function signed(string $id, string $timestamp, string $signatures, string $raw, string $secret, ?int $now = null): bool
    {
        if ($secret === '' || $id === '' || ! ctype_digit($timestamp) || abs(($now ?? time()) - (int) $timestamp) > 300) {
            return false;
        }
        $key = str_starts_with($secret, 'whsec_') ? (string) base64_decode(substr($secret, 6), true) : $secret;
        if ($key === '') {
            return false;
        }
        $expected = base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$raw, $key, true));
        foreach (preg_split('/\s+/', trim($signatures)) as $part) {
            if (str_starts_with($part, 'v1,') && hash_equals($expected, substr($part, 3))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array> */
    public static function parse(array $payload): array
    {
        $type = (string) ($payload['type'] ?? '');
        $o = (array) ($payload['data']['object'] ?? []);
        if (str_starts_with($type, 'account.')) {
            $channel = self::CHANNELS[$o['platform'] ?? ''] ?? null;

            return $channel && ! empty($o['id']) ? [['type' => $type, 'channel' => $channel, 'account' => (string) $o['id']]] : [];
        }
        $channel = self::CHANNELS[$o['platform'] ?? ''] ?? null;
        $id = (string) ($o['id'] ?? '');
        if (! $channel || $id === '' || empty($o['accountId'])) {
            return [];
        }
        $base = ['channel' => $channel, 'account' => (string) $o['accountId']];
        if (in_array($type, ['message.delivered', 'message.read', 'message.failed'], true)) {
            return [$base + ['type' => 'status', 'id' => $id, 'status' => substr($type, 8),
                'error' => $o['deliveryError']['message'] ?? $o['deliveryError']['title'] ?? null]];
        }
        if (! in_array($type, ['message.received', 'message.sent'], true) || empty($o['conversationId'])) {
            return [];
        }
        $echo = $type === 'message.sent' || ($o['direction'] ?? '') === 'outgoing';
        $sender = $echo ? '' : (string) ($o['senderId'] ?? '');
        if (! $echo && $sender === '') {
            return [];
        }
        $phone = ! $echo && $channel === 'whatsapp' ? (string) ($o['senderPhoneNumber'] ?? (preg_match('/^\+?\d{7,15}$/', $sender) ? $sender : '')) : '';
        $message = $base + [
            'type' => 'message', 'echo' => $echo, 'conversation' => (string) $o['conversationId'], 'contact' => $sender,
            'alt' => null, 'phone' => $phone !== '' ? ltrim($phone, '+') : null, 'name' => $echo ? null : ($o['senderName'] ?? null),
            'api' => ($o['sentVia'] ?? null) === 'api', 'standby' => (bool) ($o['metadata']['standby'] ?? false),
            'at' => strtotime((string) ($o['sentAt'] ?? $o['createdAt'] ?? $payload['createdAt'] ?? '')) ?: time(),
        ];
        $text = $o['message'] ?? $o['text'] ?? null;
        $files = [];
        foreach ((array) ($o['attachments'] ?? []) as $a) {
            $kind = ['image' => 'image', 'sticker' => 'image', 'video' => 'video', 'audio' => 'audio', 'file' => 'file', 'document' => 'file'][$a['type'] ?? ''] ?? null;
            $url = $a['url'] ?? null;
            if ($kind && $url) {
                $files[] = [$kind, $url];
            } else {
                // Shares and unavailable files are shown as a link or a note.
                $text = trim(($text ?? '')."\n".($url ?? 'Attachment: open it in the app'));
            }
        }
        if (! $files) {
            return [$message + ['id' => $id, 'kind' => 'text', 'text' => $text, 'media' => null]];
        }
        $events = [];
        foreach ($files as $n => [$kind, $url]) {
            $events[] = $message + ['id' => $n ? $id.':'.$n : $id, 'kind' => $kind, 'text' => $n ? null : $text, 'media' => ['url' => $url, 'name' => null]];
        }

        return $events;
    }
}
