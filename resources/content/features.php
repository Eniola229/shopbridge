<?php

// The starting catalogue. key => [name, area, unit, Plan 1, Plan 2, Plan 3].
// unit null = on or off. For features with a unit: a number is the limit, false is off, null is no limit.
return [
    'stores' => ['Stores', 'Business', 'stores', 1, 3, 10],
    'team_members' => ['Team members (owner included)', 'Business', 'people', 2, 5, 15],
    'custom_domain' => ['Custom domain', 'Business', null, false, false, true],

    'products' => ['Products', 'Commerce', 'products', 100, 1000, 10000],
    'digital_products' => ['Digital products', 'Commerce', null, true, true, true],
    'bundles' => ['Product bundles', 'Commerce', null, true, true, true],
    'related_products' => ['Related products', 'Commerce', null, true, true, true],
    'discount_codes' => ['Discount codes', 'Commerce', null, true, true, true],
    'import_export' => ['CSV product import', 'Commerce', null, true, true, true],
    'bookings' => ['Bookings', 'Commerce', null, true, true, true],
    'bookable_items' => ['Bookable items', 'Commerce', 'items', 20, 100, 500],
    'merchant_payments' => ['Take customer payments', 'Commerce', null, true, true, true],
    'shipping' => ['Shipping carriers', 'Commerce', null, true, true, true],

    'storage_gb' => ['Storage', 'Media', 'GB', 2, 10, 50],
    'max_file_mb' => ['Largest file', 'Media', 'MB', 25, 100, 200],

    'channels' => ['Connected channels', 'Messaging', 'channels', 2, 4, null],
    'channel_whatsapp' => ['WhatsApp', 'Messaging', null, true, true, true],
    'channel_instagram' => ['Instagram', 'Messaging', null, true, true, true],
    'channel_messenger' => ['Facebook Messenger', 'Messaging', null, true, true, true],
    'channel_x' => ['X', 'Messaging', null, true, true, true],
    'unified_inbox' => ['Unified inbox and human takeover', 'Messaging', null, true, true, true],

    'ai_setup' => ['AI setup assistant', 'AI', null, true, true, true],
    'ai_sales_agent' => ['AI sales agent', 'AI', null, true, true, true],
    'ai_conversations' => ['AI conversations a month', 'AI', 'conversations', 300, 1500, 4000],
    'ai_descriptions' => ['AI product descriptions', 'AI', null, true, true, true],
    'availability_checks' => ['Availability checks a month', 'AI', 'checks', 100, 500, 1500],
    'voice' => ['Voice notes and voiceover', 'AI', null, true, true, true],
    'translation' => ['Translation and languages', 'AI', null, true, true, true],
    'sentiment' => ['Sentiment detection', 'AI', null, false, true, true],
    'business_manager' => ['AI business manager', 'AI', null, false, true, true],

    'ai_images' => ['AI images a month', 'AI Studio', 'images', 20, 100, 300],
    'ai_video' => ['AI video', 'AI Studio', null, true, true, true],
    'video_seconds_per_month' => ['Video seconds a month', 'AI Studio', 'seconds', 24, 120, 300],
    'video_max_seconds' => ['Longest video', 'AI Studio', 'seconds', 8, 30, 60],
    'video_max_scene_seconds' => ['Longest scene', 'AI Studio', 'seconds', 8, 10, 15],
    'video_max_scenes' => ['Scenes per video', 'AI Studio', 'scenes', 1, 4, 8],
    'videos_per_day' => ['Videos a day', 'AI Studio', 'videos', 3, 10, 20],
    'video_max_height' => ['Highest resolution', 'AI Studio', 'p', 720, 1080, 1080],
    'video_ratio_9_16' => ['Video shape 9:16', 'AI Studio', null, true, true, true],
    'video_ratio_1_1' => ['Video shape 1:1', 'AI Studio', null, true, true, true],
    'video_ratio_16_9' => ['Video shape 16:9', 'AI Studio', null, true, true, true],

    'crm' => ['Customer management', 'Growth', null, true, true, true],
    'automation' => ['Automation', 'Growth', null, false, true, true],
    'campaigns' => ['Campaigns', 'Growth', null, false, true, true],
    'newsletters' => ['Newsletters', 'Growth', null, false, true, true],
    'loyalty_referrals' => ['Loyalty and referrals', 'Growth', null, false, true, true],
];
