<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="icon" href="{{ \App\Support\Brand::favicon() ?: 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" rx="8" fill="#0F172A"/><circle cx="16" cy="16" r="8" fill="#FF6B5B"/></svg>') }}">
<script src="{{ asset('dashboard/js/head.js') }}"></script>
<link rel="stylesheet" href="{{ asset('css/tokens.css') }}?v=2">
<link rel="stylesheet" href="{{ asset('dashboard/css/app.css') }}">
<link rel="stylesheet" href="{{ asset('dashboard/css/shopbridge-theme.css') }}?v=2">
<script type="module" crossorigin src="{{ asset('dashboard/js/app.js') }}"></script>
<link rel="stylesheet" href="{{ asset('dashboard/css/shopbridge-app-ui.css') }}">
<link rel="stylesheet" href="{{ asset('dashboard/css/shopbridge-notify.css') }}?v=4">
