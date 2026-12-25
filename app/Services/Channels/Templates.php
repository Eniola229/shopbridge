<?php

namespace App\Services\Channels;

use App\Models\ChannelConnection;
use Illuminate\Support\Facades\Cache;

/** Approved WhatsApp message templates, read from Zernio, and the values each one needs. */
class Templates
{
    public function __construct(private ZernioClient $zernio)
    {
    }

    /** @return list<array> */
    public function approved(ChannelConnection $c): array
    {
        return Cache::remember('wa-templates:'.$c->external_id, 120, function () use ($c) {
            $query = ['status' => 'APPROVED', 'limit' => 100];
            $all = [];
            $pages = 0;
            do {
                $page = $this->zernio->call('get', '/channels/whatsapp/'.rawurlencode($c->external_id).'/templates', $query);
                array_push($all, ...($page['data'] ?? []));
                $query['cursor'] = $page['pagination']['nextCursor'] ?? null;
            } while ($query['cursor'] && ++$pages < 5);

            return array_values(array_filter($all, fn ($t) => ($t['status'] ?? '') === 'APPROVED'));
        });
    }

    /**
     * @return array{name: string, language: string, category: string, supported: bool, preview: string, fields: list<array>}
     */
    public static function describe(array $t): array
    {
        $fields = [];
        $preview = [];
        $supported = strtoupper($t['category'] ?? '') !== 'AUTHENTICATION';
        foreach ((array) ($t['components'] ?? []) as $part) {
            $type = strtoupper($part['type'] ?? '');
            $text = (string) ($part['text'] ?? '');
            if ($type === 'HEADER') {
                $format = strtoupper($part['format'] ?? 'TEXT');
                if (in_array($format, ['IMAGE', 'VIDEO', 'DOCUMENT'], true)) {
                    $fields[] = ['key' => 'header_media', 'label' => 'Link to the '.strtolower($format).' (https)', 'kind' => strtolower($format)];
                } elseif ($format === 'TEXT') {
                    foreach (self::variables($text) as $v) {
                        $fields[] = ['key' => 'header_'.$v, 'label' => 'Heading {{'.$v.'}}', 'kind' => 'header', 'var' => $v];
                    }
                    $preview[] = $text;
                } else {
                    $supported = false;
                }
            } elseif ($type === 'BODY') {
                foreach (self::variables($text) as $v) {
                    $fields[] = ['key' => 'body_'.$v, 'label' => 'Message {{'.$v.'}}', 'kind' => 'body', 'var' => $v];
                }
                $preview[] = $text;
            } elseif ($type === 'FOOTER') {
                $preview[] = $text;
            } elseif ($type === 'BUTTONS') {
                foreach ((array) ($part['buttons'] ?? []) as $i => $b) {
                    $button = strtoupper($b['type'] ?? '');
                    if ($button === 'URL' && self::variables((string) ($b['url'] ?? ''))) {
                        $fields[] = ['key' => 'url_'.$i, 'label' => 'End of the link for "'.($b['text'] ?? 'Button').'"', 'kind' => 'url', 'index' => $i];
                    } elseif ($button === 'COPY_CODE') {
                        $fields[] = ['key' => 'code_'.$i, 'label' => 'Code to copy', 'kind' => 'code', 'index' => $i];
                    } elseif (! in_array($button, ['URL', 'PHONE_NUMBER', 'QUICK_REPLY'], true)) {
                        $supported = false;
                    }
                }
            } else {
                $supported = false;
            }
        }

        return ['name' => (string) $t['name'], 'language' => (string) $t['language'], 'category' => strtoupper($t['category'] ?? ''),
            'supported' => $supported, 'preview' => implode("\n\n", array_filter($preview)), 'fields' => $fields];
    }

    /**
     * @return array{components: list<array>, text: string} the send components and the words the customer will read
     */
    public static function build(array $template, array $values): array
    {
        $info = self::describe($template);
        if (! $info['supported']) {
            throw new ChannelException('This kind of template cannot be sent from the inbox.');
        }
        $header = [];
        $body = [];
        $buttons = [];
        $words = $info['preview'];
        foreach ($info['fields'] as $f) {
            // Meta refuses new lines and long runs of spaces inside a value.
            $value = trim((string) preg_replace('/\s+/u', ' ', (string) ($values[$f['key']] ?? '')));
            if ($value === '') {
                throw new ChannelException('Fill in: '.$f['label'].'.');
            }
            if (in_array($f['kind'], ['image', 'video', 'document'], true)) {
                if (! str_starts_with($value, 'https://') || ! filter_var($value, FILTER_VALIDATE_URL)) {
                    throw new ChannelException('The file link must be a full https address.');
                }
                $header[] = ['type' => $f['kind'], $f['kind'] => ['link' => $value]];
            } elseif (in_array($f['kind'], ['header', 'body'], true)) {
                $param = ['type' => 'text', 'text' => $value] + (ctype_digit($f['var']) ? [] : ['parameter_name' => $f['var']]);
                if ($f['kind'] === 'header') {
                    $header[] = $param;
                } else {
                    $body[] = $param;
                }
                $words = (string) preg_replace_callback('/\{\{\s*'.preg_quote($f['var'], '/').'\s*\}\}/', fn () => $value, $words, 1);
            } elseif ($f['kind'] === 'url') {
                $buttons[] = ['type' => 'button', 'sub_type' => 'url', 'index' => $f['index'], 'parameters' => [['type' => 'text', 'text' => $value]]];
            } else {
                $buttons[] = ['type' => 'button', 'sub_type' => 'copy_code', 'index' => $f['index'], 'parameters' => [['type' => 'coupon_code', 'coupon_code' => $value]]];
            }
        }
        $components = [];
        if ($header) {
            $components[] = ['type' => 'header', 'parameters' => $header];
        }
        if ($body) {
            $components[] = ['type' => 'body', 'parameters' => $body];
        }

        return ['components' => array_merge($components, $buttons), 'text' => $words !== '' ? $words : 'Template: '.$info['name']];
    }

    /** @return list<string> placeholders in the order Meta expects them */
    private static function variables(string $text): array
    {
        preg_match_all('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', $text, $m);
        $found = array_values(array_unique($m[1]));
        if ($found && count(array_filter($found, 'ctype_digit')) === count($found)) {
            sort($found, SORT_NUMERIC);
        }

        return array_map('strval', $found);
    }
}
