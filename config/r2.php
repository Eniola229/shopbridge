<?php

return [
    'key' => env('R2_KEY'),
    'secret' => env('R2_SECRET'),
    'bucket' => env('R2_BUCKET'),
    'endpoint' => env('R2_ENDPOINT'),
    // Must be a bucket with NO public access.
    'private_bucket' => env('R2_PRIVATE_BUCKET'),
    'public_url' => env('R2_PUBLIC_URL'),
    'region' => env('R2_REGION', 'auto'),
    'presign_minutes' => env('R2_PRESIGN_MINUTES', 15),
];