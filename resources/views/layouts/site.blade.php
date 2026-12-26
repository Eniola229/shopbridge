@php
  $brand = \App\Support\Brand::name();
  $fullTitle = ($home ?? false) ? $title : $title.' | '.$brand;
  $path = ltrim(request()->path(), '/'); $path = $path === '/' ? '' : $path;
  $canonical = url($path);
  $share = \App\Support\Brand::shareImage();
  $ld = array_merge([
    ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $brand, 'url' => url('/'), 'logo' => \App\Support\Brand::logo('light'), 'sameAs' => array_values(\App\Support\Brand::socials())],
    ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $brand, 'url' => url('/')],
  ], $jsonld ?? []);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $fullTitle }}</title>
<meta name="robots" content="{{ request()->routeIs('unsubscribe.*') ? 'noindex, nofollow' : 'index, follow, max-image-preview:large' }}">
<meta property="og:locale" content="en_US">
@if (config('tracking.search_console'))<meta name="google-site-verification" content="{{ config('tracking.search_console') }}">@endif
<meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags($description ?? ''), 160) }}">
<link rel="canonical" href="{{ $canonical }}">
<meta property="og:type" content="website"><meta property="og:site_name" content="{{ $brand }}"><meta property="og:title" content="{{ $fullTitle }}">
<meta property="og:description" content="{{ \Illuminate\Support\Str::limit(strip_tags($description ?? ''), 200) }}"><meta property="og:url" content="{{ $canonical }}">
@if ($share)<meta property="og:image" content="{{ $share }}"><meta name="twitter:card" content="summary_large_image">@else<meta name="twitter:card" content="summary">@endif
<link rel="icon" href="{{ \App\Support\Brand::favicon() ?: 'data:image/svg+xml,'.rawurlencode('<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 32 32%22><rect width=%2232%22 height=%2232%22 rx=%228%22 fill=%22%230F172A%22/><circle cx=%2216%22 cy=%2216%22 r=%278%22 fill=%22%23FF6B5B%22/></svg>') }}">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="stylesheet" href="{{ asset('css/tokens.css') }}?v=2">
<link rel="stylesheet" href="{{ asset('css/marketing.css') }}?v=5">
<link rel="stylesheet" href="{{ asset('css/pz-delight.css') }}?v=2"><link rel="stylesheet" href="{{ asset('css/shopbridge.css') }}">
<script>try{var t=localStorage.getItem('pz_theme');if(t==='light'||t==='dark'){document.documentElement.setAttribute('data-theme',t)}}catch(e){}</script>
@foreach ($ld as $block)<script type="application/ld+json">{!! json_encode(array_filter($block, fn ($v) => $v !== null && $v !== []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>@endforeach
@stack('head')
</head>
<body>
<a class="pz-skip" href="#main">Skip to content</a>
@if ($b = \App\Support\Brand::banner())
  <div class="pz-banner">@if ($b['link'])<a href="{{ $b['link'] }}">{{ $b['text'] }} <x-icon name="arrow-right" /></a>@else{{ $b['text'] }}@endif</div>
@endif
@include('partials.site-header')
<main id="main">@yield('content')</main>
@include('partials.site-footer')
@include('partials.cookie-banner')
@include('partials.pip-helper')
<script src="{{ asset('js/marketing.js') }}" defer></script>
<script src="{{ asset('js/pz-delight.js') }}" defer></script>
@stack('scripts')
@include('partials.tracking')
</body>
</html>
