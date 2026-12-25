<?php

namespace App\Services;

use RuntimeException;

/** Fetches a link a stranger supplied without letting it reach our own network (SSRF). */
class SafeFetcher
{
    private const MAX_BYTES = 5 * 1048576;

    /** @return array{body: string, type: string, url: string} */
    public function fetch(string $url): array
    {
        for ($hop = 0; $hop <= 3; $hop++) {
            [$host, $port] = $this->parts($url);
            $ips = $this->resolve($host);
            if (! $ips || array_filter($ips, fn ($ip) => ! self::isPublic($ip))) {
                throw new RuntimeException('That link cannot be opened.');
            }
            // The address is pinned to the one just checked, so DNS cannot change in between.
            $r = $this->request($url, $host, $port, $ips[0]);
            if ($r['status'] >= 300 && $r['status'] < 400 && $r['location']) {
                $url = $r['location'];
                continue;
            }
            if ($r['status'] !== 200) {
                throw new RuntimeException('That link did not open (HTTP '.$r['status'].').');
            }

            return ['body' => $r['body'], 'type' => $r['type'], 'url' => $url];
        }
        throw new RuntimeException('That link redirects too many times.');
    }

    public static function isPublic(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        $n = ip2long($ip);
        foreach (['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15', '224.0.0.0/4'] as $range) {
            [$base, $bits] = explode('/', $range);
            if ($n >> (32 - $bits) === ip2long($base) >> (32 - $bits)) {
                return false;
            }
        }

        return true;
    }

    private function parts(string $url): array
    {
        $p = parse_url($url);
        $scheme = strtolower($p['scheme'] ?? '');
        $port = $p['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array($scheme, ['http', 'https'], true) || empty($p['host']) || isset($p['user']) || isset($p['pass']) || ! in_array($port, [80, 443], true)) {
            throw new RuntimeException('Use an ordinary http or https link.');
        }

        return [$p['host'], $port];
    }

    protected function resolve(string $host): array
    {
        return gethostbynamel($host) ?: [];
    }

    /** @return array{status: int, body: string, type: string, location: ?string} */
    protected function request(string $url, string $host, int $port, string $ip): array
    {
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RESOLVE => ["$host:$port:$ip"], CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT => 'ShopbridgeLinkCheck/1.0',
            CURLOPT_WRITEFUNCTION => function ($c, $chunk) use (&$body) {
                $body .= $chunk;

                return strlen($body) > self::MAX_BYTES ? 0 : strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $result = [
            'status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'body' => $body,
            'type' => strtolower(trim(explode(';', (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE))[0])),
            'location' => curl_getinfo($ch, CURLINFO_REDIRECT_URL) ?: null,
        ];
        curl_close($ch);
        if (! $ok) {
            throw new RuntimeException('That link could not be read.');
        }

        return $result;
    }
}
