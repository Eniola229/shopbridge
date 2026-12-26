@php
  $brand = \App\Support\Brand::name();
  // The little "where am I" card on the right. Each page says which flow and which step it is.
  $flows = [
    'signup' => [['Make your account', 'Takes about a minute'], ['Confirm your email', 'We send you a link'], ['Add your products', 'One simple step at a time'], ['Start selling', 'Where your customers chat']],
    'login'  => [['Log in', 'You are here'], ['Open your dashboard', 'It shows what to do next'], ['Manage your shop', 'Pick up where you stopped']],
    'reset'  => [['Ask for a link', 'Type your email'], ['Check your email', 'Open the link'], ['Choose a new password', 'Then log in']],
  ];
  $flow = trim($__env->yieldContent('flow')) ?: 'signup';
  $now = (int) (trim($__env->yieldContent('step')) ?: 1);
  $steps = $flows[$flow] ?? $flows['signup'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title') | {{ $brand }}</title>
<meta name="robots" content="noindex, follow"><meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="icon" href="{{ \App\Support\Brand::favicon() ?: 'data:,' }}">
<link rel="stylesheet" href="{{ asset('css/tokens.css') }}?v=2"><link rel="stylesheet" href="{{ asset('css/marketing.css') }}?v=5"><link rel="stylesheet" href="{{ asset('css/pz-delight.css') }}?v=2">
<script>try{var t=localStorage.getItem('pz_theme');if(t==='light'||t==='dark'){document.documentElement.setAttribute('data-theme',t)}}catch(e){}</script>
</head>
<body>
<div class="pz-auth">
  <div class="pz-auth-form"><div class="pz-box">
    <p><a class="pz-logo-link" href="{{ route('home') }}"><x-brand /></a></p>
    <div class="pz-hello"><x-mascot :size="84" mood="wave" /><div class="pz-bubble" data-pz-say aria-live="polite">@hasSection('hello')@yield('hello')@else Hi! I am Pip. I will help you.@endif</div></div>
    <h1>@yield('title')</h1>
    @hasSection('lead')<p class="pz-lead" style="font-size:1.05rem">@yield('lead')</p>@endif
    @if (session('status'))<div class="pz-alert" role="status">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="pz-alert bad" role="alert">{{ session('error') }}</div>@endif
    @yield('content')
    @yield('below')
  </div></div>
  <div class="pz-auth-side">@php
      $route = (string) request()->route()?->getName();
      $sidePage = match (true) { str_starts_with($route, 'password.') => 'password', str_starts_with($route, 'verification.') => 'verify', str_starts_with($route, 'team.invite') => 'invite', str_starts_with($route, 'two-factor') => 'two_factor', default => $route };
    @endphp
    <x-media :slot_key="\App\Support\Media::has($sidePage.'.side') ? $sidePage.'.side' : 'auth.side_media'" tint="2" label="" />
    <div class="pz-auth-card" aria-label="Your steps">
      <h2>{{ $flow === 'login' ? 'Welcome back. Here is what is next.' : ($flow === 'reset' ? 'Three quick steps.' : 'Your way to selling') }}</h2>
      <ol>@foreach ($steps as $i => [$t, $s])<li class="{{ $i + 1 < $now ? 'done' : ($i + 1 === $now ? 'now' : 'later') }}"><b>@if ($i + 1 < $now)<x-icon name="check" />@else{{ $i + 1 }}@endif</b><span><strong>{{ $t }}</strong><small>{{ $s }}</small></span></li>@endforeach</ol>
    </div>
  </div>
</div>
<script src="{{ asset('js/marketing.js') }}" defer></script>
<script src="{{ asset('js/pz-delight.js') }}" defer></script>
@include('partials.cookie-banner')
@include('partials.tracking')
</body></html>
