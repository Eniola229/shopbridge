<?php

namespace App\Services\Ai\Media;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** fal.ai queue API: https://fal.ai/docs/api-reference/inference-api */
class FalDriver implements MediaDriver
{
    private const HOST = 'queue.fal.run';

    public function submit(array $model, string $key, array $input): array
    {
        $r = $this->http($key)->post('https://'.self::HOST.'/'.ltrim($model['model'], '/'), $input);
        if (! $r->successful()) {
            throw new RuntimeException('The provider refused the request (HTTP '.$r->status().'). '.$this->said($r->json()));
        }
        // The provider says where to look; the addresses are not built here.
        $remote = ['status_url' => (string) $r->json('status_url'), 'response_url' => (string) $r->json('response_url')];
        foreach ($remote as $url) {
            $this->trusted($url);
        }

        return $remote;
    }

    public function check(string $key, array $remote): array
    {
        $status = $this->http($key)->get($this->trusted($remote['status_url']));
        if ($status->serverError() || $status->status() === 429) {
            return ['state' => 'pending', 'url' => null, 'error' => null];
        }
        if (! $status->successful()) {
            return ['state' => 'failed', 'url' => null, 'error' => 'The provider lost this job (HTTP '.$status->status().').'];
        }
        if ($status->json('status') !== 'COMPLETED') {
            return ['state' => 'pending', 'url' => null, 'error' => null];
        }
        // A failed job is also "COMPLETED"; the result says which it was.
        $r = $this->http($key)->get($this->trusted($remote['response_url']));
        $url = $r->json('video.url') ?? $r->json('images.0.url') ?? $r->json('audio.url');
        if (! $r->successful() || ! is_string($url)) {
            return ['state' => 'failed', 'url' => null, 'error' => 'The provider could not make this. '.$this->said($r->json())];
        }

        return ['state' => 'done', 'url' => $url, 'error' => null];
    }

    private function http(string $key)
    {
        return Http::timeout(40)->withOptions(['allow_redirects' => false])->acceptJson()->withHeaders(['Authorization' => 'Key '.$key]);
    }

    private function trusted(string $url): string
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_HOST) !== self::HOST) {
            throw new RuntimeException('The provider sent an unexpected address.');
        }

        return $url;
    }

    private function said(?array $body): string
    {
        $d = $body['detail'] ?? null;
        $text = is_string($d) ? $d : (is_array($d) ? (string) ($d[0]['msg'] ?? '') : '');

        return mb_substr($text, 0, 180);
    }
}
