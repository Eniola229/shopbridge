<?php

namespace App\Support;

use Illuminate\Http\Request;

class VisitorCountry
{
    /** Two-letter country from Cloudflare's CF-IPCountry header, or null when unknown. */
    public static function fromRequest(Request $request): ?string
    {
        $code = strtoupper((string) $request->header('CF-IPCountry'));

        return preg_match('/^[A-Z]{2}$/', $code) && ! in_array($code, ['XX', 'T1'], true) ? $code : null;
    }

    public static function currency(?string $country): string
    {
        return ['GB' => 'GBP', 'NG' => 'NGN', 'GH' => 'GHS', 'KE' => 'KES', 'ZA' => 'ZAR', 'CA' => 'CAD', 'AU' => 'AUD', 'IN' => 'INR', 'AE' => 'AED', 'IE' => 'EUR', 'FR' => 'EUR', 'DE' => 'EUR', 'ES' => 'EUR', 'IT' => 'EUR', 'NL' => 'EUR',
            'AT' => 'EUR', 'BE' => 'EUR', 'BG' => 'EUR', 'CY' => 'EUR', 'EE' => 'EUR', 'FI' => 'EUR', 'GR' => 'EUR', 'HR' => 'EUR', 'LT' => 'EUR', 'LU' => 'EUR', 'LV' => 'EUR', 'MT' => 'EUR', 'PT' => 'EUR', 'SI' => 'EUR', 'SK' => 'EUR'][$country] ?? 'USD';
    }
}
