<?php

return [

    'gemini' => ['key' => env('GEMINI_API_KEY')],
    // Browser push. Make a pair with: php artisan shopbridge:vapid
    'vapid' => ['public' => env('VAPID_PUBLIC_KEY'), 'private' => env('VAPID_PRIVATE_KEY')],

    'brevo' => ['key' => env('BREVO_API_KEY'), 'webhook_token' => env('BREVO_WEBHOOK_TOKEN')],
    'google' => ['client_id' => env('GOOGLE_CLIENT_ID'), 'client_secret' => env('GOOGLE_CLIENT_SECRET'), 'redirect' => env('GOOGLE_REDIRECT_URI')],

    'pxxl' => ['key' => env('PXXL_API_KEY'), 'project' => env('PXXL_PROJECT_ID')],

    'zernio' => [
        'webhook_url' => env('ZERNIO_WEBHOOK_URL'),
    ],
];
