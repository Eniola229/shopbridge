<?php

namespace App\Services\Channels;

use App\Contracts\MessagingChannel;
use App\Models\ChannelConnection;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

abstract class Driver implements MessagingChannel
{
    protected const MB = 1048576;

    /** Attachments are only fetched from the platforms' own servers. */
    private const HOSTS = ['fbcdn.net', 'fbsbx.com', 'facebook.com', 'cdninstagram.com', 'instagram.com', 'whatsapp.net', 'twimg.com', 'x.com', 'twitter.com', 'zernio.com'];

    protected function http(?string $token = null): PendingRequest
    {
        $http = Http::timeout(30)->acceptJson()->withOptions(['allow_redirects' => false]);

        return $token ? $http->withToken($token) : $http;
    }

    protected function graph(string $path, string $host = 'graph.facebook.com'): string
    {
        return 'https://'.$host.'/'.config('channels.meta.version').'/'.ltrim($path, '/');
    }

    /** Returns the JSON, or throws with the platform's own explanation. */
    protected function ok(Response $r): array
    {
        if ($r->successful()) {
            return (array) $r->json();
        }
        $said = (string) ($r->json('error.message') ?? $r->json('error_description') ?? $r->json('detail') ?? $r->json('title') ?? '');

        throw new ChannelException(mb_substr('The platform refused (HTTP '.$r->status().'). '.$said, 0, 480));
    }

    public static function allowedHost(string $url): bool
    {
        $p = parse_url($url);
        $host = strtolower($p['host'] ?? '');
        if (($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['port'])) {
            return false;
        }
        foreach (self::HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    /** Streams a file, giving up past the size limit. */
    protected function fetch(string $url, ?string $token = null): string
    {
        $max = config('channels.max_media_mb') * self::MB;
        for ($hop = 0; $hop < 4; $hop++) {
            if (! self::allowedHost($url)) {
                throw new ChannelException('The attachment is at an address that is not the platform’s.');
            }
            $http = Http::timeout(60)->withOptions(['allow_redirects' => false, 'stream' => true]);
            $auth = $this->tokenFor($url, $token);
            $r = ($auth ? $http->withToken($auth) : $http)->get($url);
            if ($r->status() >= 300 && $r->status() < 400 && $r->header('Location')) {
                $url = $r->header('Location');
                continue;
            }
            if (! $r->successful()) {
                throw new ChannelException('The attachment could not be downloaded (HTTP '.$r->status().').');
            }
            $body = $r->toPsrResponse()->getBody();
            $data = '';
            while (! $body->eof()) {
                $data .= $body->read(65536);
                if (strlen($data) > $max) {
                    throw new ChannelException('The attachment is larger than '.config('channels.max_media_mb').' MB.');
                }
            }

            return $data;
        }
        throw new ChannelException('The attachment redirects too many times.');
    }

    protected function tokenFor(string $url, ?string $token): ?string
    {
        return $token;
    }

    public function contactName(ChannelConnection $c, string $contactId): ?string
    {
        return null;
    }

    public function disconnect(ChannelConnection $c): void
    {
    }
}
