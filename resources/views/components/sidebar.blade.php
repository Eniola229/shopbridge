@props(['area'])
@php
    $items = collect(config('menus.'.$area))->filter(fn ($i) => isset($i['header']) || ! isset($i['can']) || Gate::forUser(auth($area === 'admin' ? 'admin' : 'web')->user())->any((array) $i['can']))->values();
    // Drop a header that has no visible item under it.
    $items = $items->filter(function ($i, $k) use ($items) {
        if (! isset($i['header'])) { return true; }
        $next = $items->get($k + 1);
        return $next && ! isset($next['header']);
    })->values();
@endphp
<nav id="sidebar" data-area="{{ $area }}" class="sidebar js-sidebar offcanvas-lg offcanvas-start" aria-label="Main menu">
    <div class="sidebar-content js-simplebar">
        <a class="sidebar-brand" href="{{ route($area === 'admin' ? 'admin.dashboard' : 'app.dashboard') }}"><x-brand :on="$area === 'app' ? 'auto' : 'dark'" /></a>
       @if ($area === 'app' && auth('web')->user()?->canManageProducts())<div class="sidebar-cta"><a class="btn btn-primary" href="{{ route('app.products.create') }}"><x-icon name="plus" /> Add a product</a></div>@endif
        <ul class="sidebar-nav">
            @foreach ($items as $item)
                @if (isset($item['header']))
                    <li class="sidebar-header">{{ $item['header'] }}</li>
                @else
                    <li class="sidebar-item {{ request()->routeIs(...$item['patterns']) ? 'active' : '' }}">
                        <a class="sidebar-link" href="{{ route($item['route']) }}"><x-icon :name="$item['icon']" /><span class="align-middle">{{ $item['label'] }}</span></a>
                    </li>
                @endif
            @endforeach
        </ul>
        @if ($area === 'app')
        <a class="pz-side-help" href="{{ route('help') }}"><x-mascot :size="54" /><span><strong>Stuck? Ask Pip</strong><small>Read the answers or write to us</small></span></a>
        @endif
    </div>
</nav>