@php(app()->setLocale(request()->query('lang') ?: request()->getPreferredLanguage(['en','fr','es','pt','sw','ar'])))
@php(app()->setLocale(in_array(app()->getLocale(), ['en','fr','es','pt','sw','ar'], true) ? app()->getLocale() : 'en'))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ __('Your download') }} | {{ $shop }}</title>
@if ($url)<meta http-equiv="refresh" content="0;url={{ $url }}">@endif
<link rel="stylesheet" href="{{ asset('css/tokens.css') }}?v=2"><link rel="stylesheet" href="{{ asset('css/marketing.css') }}">
</head>
<body>
<main class="pz-lost"><div>
  <h1>{{ $file->name }}</h1>
  <p>{{ __('From :shop', ['shop' => $shop]) }}</p>
  @if ($url)
    <p>{{ __('Your download is starting.') }}</p>
    <a class="pz-btn pz-btn-primary pz-btn-lg" href="{{ $url }}">{{ __('Save the file') }}</a>
  @elseif ($download->usable())
    <form method="POST" action="{{ route('downloads.fetch', $token) }}">@csrf<button class="pz-btn pz-btn-primary pz-btn-lg">{{ __('Download') }}</button></form>
    <p>{{ __('Downloads left: :n', ['n' => $download->max_downloads - $download->count]) }}{{ $download->expires_at ? ' · '.$download->expires_at->format('j M Y') : '' }}</p>
  @else
    <p>{{ __('This link has expired. Ask :shop to send a new one.', ['shop' => $shop]) }}</p>
  @endif
</div></main>
</body>
</html>
