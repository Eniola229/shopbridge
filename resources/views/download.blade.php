<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Your download | {{ $shop }}</title>
@if ($url)<meta http-equiv="refresh" content="0;url={{ $url }}">@endif
<link rel="stylesheet" href="{{ asset('css/tokens.css') }}?v=2"><link rel="stylesheet" href="{{ asset('css/marketing.css') }}">
</head>
<body>
<main class="pz-lost"><div>
  <h1>{{ $file->name }}</h1>
  <p>From {{ $shop }}</p>
  @if ($url)
    <p>Your download is starting.</p>
    <a class="pz-btn pz-btn-primary pz-btn-lg" href="{{ $url }}">Save the file</a>
  @elseif ($download->usable())
    <form method="POST" action="{{ route('downloads.fetch', $token) }}">@csrf<button class="pz-btn pz-btn-primary pz-btn-lg">Download</button></form>
    <p>{{ $download->max_downloads - $download->count }} downloads left{{ $download->expires_at ? ', until '.$download->expires_at->format('j M Y') : '' }}.</p>
  @else
    <p>This link has expired. Ask {{ $shop }} to send a new one.</p>
  @endif
</div></main>
</body>
</html>
