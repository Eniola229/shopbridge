<?php

namespace App\Services\Notify;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Browser push with VAPID. The push carries no data: the service worker then asks our server
 * for the newest notice, so no message text passes through the push company.
 */
class WebPush
{
    private const HOSTS = ['fcm.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com', 'push.apple.com'];

    public static function configured(): bool
    {
        return config('services.vapid.public') && config('services.vapid.private');
    }

    /** Only real push services, so a saved address cannot make the server call anything else. */
    public static function allowed(string $endpoint): bool
    {
        $u = parse_url($endpoint);
        $host = $u['host'] ?? '';

        return ($u['scheme'] ?? '') === 'https' && ! isset($u['port'], $u['user'])
            && collect(self::HOSTS)->contains(fn ($h) => $host === $h || str_ends_with($host, '.'.$h));
    }

    public static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** @return array{public: string, private: string} a new VAPID key pair */
    public static function keys(): array
    {
        // Windows PHP (XAMPP, Laragon and others) often cannot find openssl.cnf, so we bring our own small one.
        $options = ['config' => resource_path('openssl.cnf')];
        $key = openssl_pkey_new($options + ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($key === false || ! openssl_pkey_export($key, $pem, null, $options)) {
            throw new \RuntimeException('PHP could not make the key pair: '.(openssl_error_string() ?: 'check that the openssl extension is on.'));
        }
        $ec = openssl_pkey_get_details($key)['ec'];

        return ['public' => self::b64("\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)), 'private' => base64_encode($pem)];
    }

    public function token(string $audience): string
    {
        $data = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])).'.'.self::b64(json_encode(['aud' => $audience, 'exp' => time() + 3600, 'sub' => 'mailto:'.config('mail.from.address')], JSON_UNESCAPED_SLASHES));
        openssl_sign($data, $der, base64_decode((string) config('services.vapid.private')), OPENSSL_ALGO_SHA256);
        // OpenSSL gives DER; the token needs the two 32-byte numbers side by side.
        $at = 3;
        $parts = [];
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$at]);
            $parts[] = str_pad(ltrim(substr($der, $at + 1, $len), "\0"), 32, "\0", STR_PAD_LEFT);
            $at += $len + 2;
        }

        return $data.'.'.self::b64(implode('', $parts));
    }

    public function ping(string $userId): void
    {
        if (! self::configured()) {
            return;
        }
        foreach (DB::table('push_subscriptions')->where('user_id', $userId)->get() as $s) {
            if (! self::allowed($s->endpoint)) {
                continue;
            }
            $u = parse_url($s->endpoint);
            $response = Http::timeout(5)->withOptions(['allow_redirects' => false])
                ->withHeaders(['Authorization' => 'vapid t='.$this->token('https://'.$u['host']).', k='.config('services.vapid.public'), 'TTL' => '86400'])
                ->withBody('', 'application/octet-stream')->post($s->endpoint);
            if (in_array($response->status(), [404, 410], true)) {
                DB::table('push_subscriptions')->where('id', $s->id)->delete();
            }
        }
    }
}
