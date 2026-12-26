<?php

return [
    // Stores are served at {name}.this-domain. Empty: stores use /shop/{id} links.
    'store_domain' => env('STORE_DOMAIN'),

    'name' => env('APP_NAME', 'Shopbridge'),
    'scheme' => env('APP_SCHEME', 'https'),
    'currency' => env('DEFAULT_CURRENCY', 'USD'),
    // Leave empty to serve the admin panel at /admin. Set a host (admin.example.com) to move it there.
    'admin_host' => env('ADMIN_HOST'),
    'admin' => [
        'invite_hours' => 72,
        'max_failed_logins' => 5,
        'lockout_minutes' => 15,
        'issuer' => env('TWO_FACTOR_ISSUER', 'Shopbridge Admin'),
        'ip_allowlist' => array_values(array_filter(array_map('trim', explode(',', (string) env('ADMIN_IP_ALLOWLIST'))))),
    ],
    // Footer social icons. Admin > Settings overrides these.
    'socials' => [
        'facebook' => env('SOCIAL_FACEBOOK', 'https://www.facebook.com/'),
        'instagram' => env('SOCIAL_INSTAGRAM', 'https://www.instagram.com/'),
        'x' => env('SOCIAL_X', 'https://x.com/'),
        'tiktok' => env('SOCIAL_TIKTOK', 'https://www.tiktok.com/'),
        'linkedin' => env('SOCIAL_LINKEDIN', 'https://www.linkedin.com/'),
        'youtube' => env('SOCIAL_YOUTUBE', 'https://www.youtube.com/'),
    ],
    // Digital products. Files go to the private bucket and are only reachable through a buyer's link.
    'digital' => ['max_mb' => 100, 'max_downloads' => 5, 'expiry_days' => 7, 'types' => ['application/pdf' => 'pdf', 'application/zip' => 'zip', 'application/epub+zip' => 'epub', 'audio/mpeg' => 'mp3', 'video/mp4' => 'mp4', 'image/jpeg' => 'jpg', 'image/png' => 'png']],
    // Plan limits until subscriptions arrive in Stage 4. Read only through App\Services\PlanLimits.
    'limits' => ['bookable_items' => (int) env('LIMIT_BOOKABLE_ITEMS', 100), 'availability_checks' => (int) env('LIMIT_AVAILABILITY_CHECKS', 300)],
    'uploads' => ['max_mb' => 25, 'multipart_over_mb' => 8, 'part_mb' => 5, 'types' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp']],
];
