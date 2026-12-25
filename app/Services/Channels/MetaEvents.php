<?php

namespace App\Services\Channels;

/** Turns Meta webhook bodies into one flat list of events. No database or network, so it is easy to test. */
class MetaEvents
{
    public static function signed(string $header, string $raw, array $secrets): bool
    {
        foreach (array_filter($secrets) as $secret) {
            if (hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $header)) {
                return true;
            }
        }

        return false;
    }

    public static function parse(array $payload): array
    {
        return match ($payload['object'] ?? '') {
            'whatsapp_business_account' => self::whatsapp($payload),
            'page' => self::messaging($payload, 'messenger'),
            'instagram' => self::messaging($payload, 'instagram'),
            default => [],
        };
    }

    private static function whatsapp(array $payload): array
    {
        $events = [];
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                if (($change['field'] ?? '') !== 'messages') {
                    continue;
                }
                $v = $change['value'] ?? [];
                $base = ['channel' => 'whatsapp', 'account' => (string) ($v['metadata']['phone_number_id'] ?? '')];
                foreach ($v['messages'] ?? [] as $m) {
                    $phone = isset($m['from']) ? (string) $m['from'] : null;
                    $bsuid = isset($m['from_user_id']) ? (string) $m['from_user_id'] : null;
                    $name = null;
                    foreach ($v['contacts'] ?? [] as $contact) {
                        if (($phone && ($contact['wa_id'] ?? null) === $phone) || ($bsuid && ($contact['user_id'] ?? null) === $bsuid)) {
                            $name = $contact['profile']['name'] ?? null;
                        }
                    }
                    $type = (string) ($m['type'] ?? '');
                    if ($type === 'reaction' || (! $phone && ! $bsuid)) {
                        continue;
                    }
                    $media = in_array($type, ['image', 'video', 'audio', 'document', 'sticker'], true) ? ($m[$type] ?? null) : null;
                    $text = $m['text']['body'] ?? $media['caption'] ?? $m['button']['text'] ?? $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? null;
                    if ($type === 'location') {
                        $text = 'Location: https://maps.google.com/?q='.($m['location']['latitude'] ?? '').','.($m['location']['longitude'] ?? '');
                    }
                    $events[] = $base + [
                        'type' => 'message', 'echo' => false, 'id' => (string) ($m['id'] ?? ''), 'contact' => $phone ?? $bsuid, 'alt' => $bsuid, 'phone' => $phone, 'name' => $name,
                        'kind' => ['image' => 'image', 'sticker' => 'image', 'video' => 'video', 'audio' => 'audio', 'document' => 'file'][$type] ?? 'text',
                        'text' => $text ?? ($media ? null : 'Unsupported message type: '.$type),
                        'media' => $media ? ['id' => (string) ($media['id'] ?? ''), 'name' => $media['filename'] ?? null] : null,
                        'at' => (int) ($m['timestamp'] ?? time()),
                    ];
                }
                foreach ($v['statuses'] ?? [] as $s) {
                    if (in_array($s['status'] ?? '', ['sent', 'delivered', 'read', 'failed'], true)) {
                        $events[] = $base + ['type' => 'status', 'id' => (string) ($s['id'] ?? ''), 'status' => $s['status'],
                            'error' => $s['errors'][0]['title'] ?? null];
                    }
                }
            }
        }

        return $events;
    }

    /** Messenger and Instagram share one shape. */
    private static function messaging(array $payload, string $channel): array
    {
        $events = [];
        foreach ($payload['entry'] ?? [] as $entry) {
            $base = ['channel' => $channel, 'account' => (string) ($entry['id'] ?? '')];
            foreach ($entry['messaging'] ?? [] as $m) {
                $sender = (string) ($m['sender']['id'] ?? '');
                if (isset($m['delivery']['mids'])) {
                    foreach ($m['delivery']['mids'] as $mid) {
                        $events[] = $base + ['type' => 'status', 'id' => (string) $mid, 'status' => 'delivered', 'error' => null];
                    }
                } elseif (isset($m['read'])) {
                    $events[] = isset($m['read']['mid'])
                        ? $base + ['type' => 'status', 'id' => (string) $m['read']['mid'], 'status' => 'read', 'error' => null]
                        : $base + ['type' => 'read', 'contact' => $sender, 'until' => intdiv((int) ($m['read']['watermark'] ?? 0), 1000)];
                } elseif (isset($m['message']) && ! ($m['message']['is_deleted'] ?? false)) {
                    $msg = $m['message'];
                    $echo = (bool) ($msg['is_echo'] ?? false);
                    $contact = $echo ? (string) ($m['recipient']['id'] ?? '') : $sender;
                    $parts = $msg['attachments'] ?? [];
                    $first = $parts[0] ?? null;
                    $base2 = $base + ['type' => 'message', 'echo' => $echo, 'contact' => $contact, 'alt' => null, 'phone' => null, 'name' => null,
                        'at' => intdiv((int) ($m['timestamp'] ?? time() * 1000), 1000)];
                    if ($contact === '' || empty($msg['mid'])) {
                        continue;
                    }
                    $kind = $first ? (['image' => 'image', 'video' => 'video', 'audio' => 'audio', 'file' => 'file'][$first['type'] ?? ''] ?? 'text') : 'text';
                    $url = $first['payload']['url'] ?? null;
                    $text = $msg['text'] ?? null;
                    // Shares, reels and link previews are shown as links rather than downloaded.
                    if ($first && $kind === 'text') {
                        $text = trim(($text ?? '')."\n".($url ?? 'Shared item'));
                    }
                    $events[] = $base2 + ['id' => (string) $msg['mid'], 'kind' => $kind, 'text' => $text, 'media' => $kind !== 'text' && $url ? ['url' => $url, 'name' => null] : null];
                    foreach (array_slice($parts, 1) as $n => $extra) {
                        if (in_array($extra['type'] ?? '', ['image', 'video', 'audio', 'file'], true) && ! empty($extra['payload']['url'])) {
                            $events[] = $base2 + ['id' => $msg['mid'].':'.($n + 1), 'kind' => $extra['type'], 'text' => null, 'media' => ['url' => $extra['payload']['url'], 'name' => null]];
                        }
                    }
                }
            }
        }

        return $events;
    }
}
