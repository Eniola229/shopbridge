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

    public const PAGES = ['brand' => 'Brand', 'home' => 'Home', 'features' => 'Features', 'pricing' => 'Pricing', 'help' => 'Help', 'contact' => 'Contact', 'blog' => 'Blog', 'careers' => 'Careers', 'legal' => 'Legal pages', 'auth' => 'Shared sign-in picture', 'login' => 'Log in', 'register' => 'Register', 'password' => 'Forgot and reset password', 'verify' => 'Email confirmation', 'invite' => 'Team invitation', 'two_factor' => 'Two-factor'];

    /** Every slot the site uses. The first part of a slot name is its page. */
    public static function slots(): array
    {
        $slots = self::SLOTS;
        foreach (['features' => 'Features', 'pricing' => 'Pricing', 'help' => 'Help', 'contact' => 'Contact', 'blog' => 'Blog', 'careers' => 'Careers', 'legal' => 'Legal pages'] as $page => $name) {
            $slots[$page.'.hero'] = $name.' picture';
        }
        foreach ((require resource_path('content/marketing.php'))['features'] as $slug => $feature) {
            $slots['features.'.$slug] = 'Feature: '.$feature['chip'];
        }
        $slots['auth.side_media'] = 'Side picture used when a sign-in page has none';
        foreach (['login', 'register', 'password', 'verify', 'invite', 'two_factor'] as $page) {
            $slots[$page.'.side'] = self::PAGES[$page].' side picture';
        }

        return $slots;
    }

    public static function has(string $slot): bool
    {
        return isset(array_merge(require resource_path('content/media.php'), Setting::json('media.slots'))[$slot]);
    }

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
