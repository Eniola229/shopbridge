<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The name in mystore.yourdomain.com. */
class StoreSlug
{
    public const RESERVED = ['www', 'app', 'admin', 'api', 'mail', 'smtp', 'ftp', 'cdn', 'media', 'static', 'assets', 'status', 'help', 'support', 'blog', 'docs', 'billing', 'pay', 'login', 'staging', 'dev', 'test', 'shop', 'store', 'secure', 'shopbridge'];

    public static function for(string $business): string
    {
        $row = DB::table('businesses')->where('id', $business)->first(['name', 'slug_store']);
        if ($row->slug_store) {
            return $row->slug_store;
        }
        $base = trim(substr(Str::slug($row->name), 0, 40), '-') ?: 'store';
        if (strlen($base) < 3 || in_array($base, self::RESERVED, true)) {
            $base .= '-store';
        }
        for ($slug = $base, $n = 2; DB::table('businesses')->where('slug_store', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }
        DB::table('businesses')->where('id', $business)->whereNull('slug_store')->update(['slug_store' => $slug]);

        return DB::table('businesses')->where('id', $business)->value('slug_store');
    }
}
