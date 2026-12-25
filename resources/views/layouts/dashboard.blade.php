<!DOCTYPE html>
<html lang="en">
<head>
    @include('layouts.head')
    @if ($area === 'app')<link rel="stylesheet" href="{{ asset('css/pz-delight.css') }}?v=2">@endif
    <link rel="stylesheet" href="{{ asset('css/shopbridge.css') }}">
    <title>@yield('title', 'Overview') | {{ config('shopbridge.name') }}</title>
</head>
<body>
<div class="wrapper">
    <x-sidebar :area="$area" />
    <div class="main">
        <x-topbar :area="$area" />
        <main class="content reveal-cards">
            <div class="container-fluid p-0">
                <h1 class="h3 mb-3">@yield('heading', View::yieldContent('title'))</h1>
                <x-alerts />
                @if (session('impersonator'))
                <form method="POST" action="{{ route('impersonate.stop') }}" class="alert alert-warning d-flex justify-content-between align-items-center">@csrf<span>Viewing as {{ auth('web')->user()?->email }}. Changes are turned off.</span><button class="btn btn-sm btn-dark">Stop</button></form>
                @endif
                @yield('content')
            </div>
        </main>
        <footer class="footer reveal">
            <div class="container-fluid"><div class="row text-body-secondary"><div class="col-12 text-start">
                <p class="mb-0">&copy; {{ date('Y') }} {{ config('shopbridge.name') }}</p>
            </div></div></div>
        </footer>
    </div>
</div>
@stack('scripts')
@if ($area === 'app')
@include('support.widget')
{{-- Deferred, so it runs after the page's own upload code is in place. --}}
<script src="{{ asset('js/asset-picker.js') }}?v=2" data-url="{{ route('app.assets') }}" defer></script>
<script src="{{ asset('js/pz-delight.js') }}" defer></script>
@endif
</body>
</html>
