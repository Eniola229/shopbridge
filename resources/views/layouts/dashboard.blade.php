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
                @if ($area === 'app' && ($helpFor = \App\Support\HelpCentre::forRoute(request()->route()?->getName())))
                <p class="text-end small mb-2"><a href="{{ route('help.article', $helpFor->slug) }}" target="_blank" rel="noopener"><x-icon name="circle-help" /> Help with this page</a></p>
                @endif
                <x-alerts />
                @if (session('impersonator'))
                <form method="POST" action="{{ route('impersonate.stop') }}" class="alert alert-warning d-flex justify-content-between align-items-center">@csrf<span>Viewing as {{ auth('web')->user()?->email }}. Changes are turned off.</span><button class="btn btn-sm btn-dark">Stop</button></form>
                @endif
                @if (($area ?? '') === 'app' && ! request()->routeIs('app.channels.*') && auth('web')->user()?->isBusinessOwner()
                    && \App\Models\ChannelConnection::where('status', 'reconnect')->exists())
                <div class="alert alert-warning" role="alert">Your messaging channels need to be connected again. <a class="alert-link" href="{{ route('app.channels.index') }}">Reconnect now</a></div>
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
@include('partials.notice-popup')
@include('partials.push-ask')
@include('partials.tracking')
@include('support.widget')
{{-- Deferred, so it runs after the page's own upload code is in place. --}}
<script src="{{ asset('js/asset-picker.js') }}?v=3" data-url="{{ route('app.assets') }}" defer></script>
<script src="{{ asset('js/pz-delight.js') }}" defer></script>
@endif
</body>
</html>
