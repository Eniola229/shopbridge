<?php
return [
    'notify' => env('SUPPORT_NOTIFY_EMAIL'),
    'max_mb' => 25,
    'types' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov'],
    // Quick choices shown when a user starts a chat.
    'topics' => ['Orders & delivery', 'Payments', 'Products & stock', 'Bookings', 'Plans & billing', 'Business setup', 'Login or 2FA', 'Channels', 'Studio', 'Notifications', 'Something else'],
];