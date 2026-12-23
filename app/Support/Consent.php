<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Cookie consent. Nothing marketing or analytics loads until the visitor says yes. */
class Consent
{
    public const COOKIE = 'pz_consent';

    /** @return array{analytics: bool, marketing: bool}|null null = not asked yet */
    public static function read(?Request $request = null): ?array
    {
        $request ??= request();
        $raw = $request->cookie(self::COOKIE);
        $data = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($data) ? ['analytics' => ! empty($data['a']), 'marketing' => ! empty($data['m'])] : null;
    }

    public static function marketing(?Request $request = null): bool
    {
        return self::read($request)['marketing'] ?? false;
    }
}
