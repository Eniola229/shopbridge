@php
  // Shop logo, else the Shopbridge logo from admin, else Laravel's.
  $laravel = 'https://laravel.com/img/favicon/favicon-32x32.png';
  $own = $shop->logo_key ? \App\Services\Ai\Media\MediaPipeline::url($shop->logo_key) : null;
  $icon = $own ?: (\App\Support\Brand::favicon() ?: \App\Support\Brand::logo('light')) ?: $laravel;
  $share = $own ?: (\App\Support\Brand::shareImage() ?: \App\Support\Brand::logo('light')) ?: $laravel;
@endphp
<link rel="icon" href="{{ $icon }}"><link rel="apple-touch-icon" href="{{ $icon }}">
<meta property="og:title" content="{{ $shop->name }}"><meta property="og:site_name" content="{{ $shop->name }}">
<meta property="og:description" content="{{ \Illuminate\Support\Str::limit((string) $shop->description, 200) }}">
<meta property="og:image" content="{{ $share }}"><meta name="twitter:card" content="summary">
<link rel="stylesheet" href="{{ asset('css/shop.css') }}?v=2">
