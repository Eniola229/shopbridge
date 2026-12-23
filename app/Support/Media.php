<?php

namespace App\Support;

use App\Models\Setting;

/** Site pictures by slot. Uploads in Admin > Website media win over resources/content/media.php. */
class Media
{
    public const SLOTS = [
        'brand.logo_light' => 'Logo (light backgrounds)',
        'brand.logo_dark' => 'Logo (dark backgrounds)',
        'brand.favicon' => 'Favicon',
        'brand.share' => 'Share image',
        'home.hero_media' => 'Home hero image or video',
        'home.how_1' => 'How it works, step 1',
        'home.how_2' => 'How it works, step 2',
        'home.how_3' => 'How it works, step 3',
        'home.how_4' => 'How it works, step 4',
        'home.panel_1' => 'Home panel 1',
        'home.panel_2' => 'Home panel 2',
        'home.panel_3' => 'Home panel 3',
        'home.panel_4' => 'Home panel 4',
    ];

    public static function get(string $slot): ?array
    {
        $map = array_merge(require resource_path('content/media.php'), Setting::json('media.slots'));
        $base = rtrim((string) config('r2.public_url'), '/');
        if (! isset($map[$slot]) || ! $base) {
            return null;
        }
        $key = $map[$slot];

        return ['url' => $base.'/'.$key, 'kind' => str_ends_with($key, '.mp4') ? 'video' : 'image', 'alt' => '', 'poster' => null];
    }
}
