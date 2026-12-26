<?php

// Platform keys for the messaging channels. A channel can only be connected once its keys are set.
return [
    // All messaging goes through Zernio. The meta, instagram and x keys below are unused and go once Zernio is tested.
    // The provider's name as owners see it when they connect a channel.
    'provider_name' => env('CHANNEL_PROVIDER_NAME') ?: 'our messaging provider',
    'zernio' => [
        'api_key' => env('ZERNIO_API_KEY'),
        'webhook_secret' => env('ZERNIO_WEBHOOK_SECRET'),
        'base_url' => env('ZERNIO_BASE_URL', 'https://api.zernio.com/v2'),
        // Replies typed by a person up to 7 days later on Messenger and Instagram.
        'human_agent' => (bool) env('ZERNIO_HUMAN_AGENT', false),
    ],
    'meta' => [
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'verify_token' => env('META_VERIFY_TOKEN'),
        'version' => env('META_GRAPH_VERSION', 'v26.0'),
        // WhatsApp Embedded Signup and (optional) Facebook Login for Business configuration IDs.
        'whatsapp_config_id' => env('META_WHATSAPP_CONFIG_ID'),
        'messenger_config_id' => env('META_MESSENGER_CONFIG_ID'),
        // Turn on only after Meta approves the Human Agent feature (replies up to 7 days).
        'human_agent' => (bool) env('META_HUMAN_AGENT', false),
    ],
    'instagram' => ['app_id' => env('INSTAGRAM_APP_ID'), 'app_secret' => env('INSTAGRAM_APP_SECRET')],
    'x' => [
        'client_id' => env('X_CLIENT_ID'),
        'client_secret' => env('X_CLIENT_SECRET'),
        // X bills for what is read, so messages are collected on this interval, not continuously.
        'poll_minutes' => max(1, (int) env('X_POLL_MINUTES', 2)),
    ],
    // Pusher, or a self-hosted Laravel Reverb server. Leave empty to rely on short polling.
    'realtime' => [
        'app_id' => env('REALTIME_APP_ID'),
        'key' => env('REALTIME_KEY'),
        'secret' => env('REALTIME_SECRET'),
        'api_host' => env('REALTIME_API_HOST', 'api-'.env('REALTIME_CLUSTER', 'eu').'.pusher.com'),
        'ws_host' => env('REALTIME_WS_HOST', 'ws-'.env('REALTIME_CLUSTER', 'eu').'.pusher.com'),
    ],
    // Largest attachment stored or sent, in MB.
    'max_media_mb' => 25,
];
