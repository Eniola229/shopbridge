<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title') | {{ \App\Support\Brand::name() }}</title>
<meta name="robots" content="noindex, nofollow">
<link rel="stylesheet" href="{{ asset('css/tokens.css') }}?v=2"><link rel="stylesheet" href="{{ asset('css/marketing.css') }}"><link rel="stylesheet" href="{{ asset('css/pz-delight.css') }}?v=2">
<script>try{var t=localStorage.getItem('pz_theme');if(t==='light'||t==='dark'){document.documentElement.setAttribute('data-theme',t)}}catch(e){}</script>
</head>
<body>
<main class="pz-lost"><div>
  <x-mascot :size="150" :mood="trim($__env->yieldContent('mood')) ?: 'sad'" />
  <div class="pz-lost-code">@yield('code')</div>
  <h1>@yield('title')</h1>
  <p>@yield('message')</p>
  <div class="pz-btn-row" style="justify-content:center">
    @hasSection('actions')@yield('actions')@else
      <a class="pz-btn pz-btn-primary pz-btn-lg" href="{{ url('/') }}">Take me home <x-icon name="arrow-right" /></a>
      <a class="pz-btn pz-btn-ghost pz-btn-lg" href="{{ route('contact') }}">Tell us</a>
    @endif
  </div>
</div></main>
<script src="{{ asset('js/pz-delight.js') }}" defer></script>
</body></html>
