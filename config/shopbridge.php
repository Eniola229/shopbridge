<?php

return [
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
    'uploads' => ['max_mb' => 10, 'types' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp']],
];
