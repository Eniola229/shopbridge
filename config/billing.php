<?php

return [
    'bachs' => [
        'secret_key' => env('BACHS_SECRET_KEY'),
        // Comma separated, so two secrets work during a rotation.
        'webhook_secrets' => array_values(array_filter(array_map('trim', explode(',', (string) env('BACHS_WEBHOOK_SECRET'))))),
    ],
];
