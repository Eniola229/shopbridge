<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta http-equiv="refresh" content="{{ config('tracking.meta.pixel_id') || config('tracking.tiktok.pixel_id') || config('tracking.x.pixel_id') || config('tracking.ga4.measurement_id') || config('tracking.google_ads.id') ? 1 : 0 }};url={{ $url }}"><title>Secure payment</title></head>
<body style="font-family:system-ui;text-align:center;padding:48px"><p>Taking you to secure payment...</p><p><a href="{{ $url }}">Continue</a></p>@include('partials.tracking')
</body></html>
