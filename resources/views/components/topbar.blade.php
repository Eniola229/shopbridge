@props(['area'])
@php $person = $area === 'admin' ? auth('admin')->user() : auth('web')->user(); @endphp
<nav class="navbar navbar-expand navbar-light navbar-bg" aria-label="Top bar">
    <button type="button" class="sidebar-toggle js-sidebar-toggle" aria-controls="sidebar" aria-expanded="true" aria-label="Collapse sidebar"><i class="hamburger align-self-center"></i></button>
    <div class="navbar-collapse collapse">
        <ul class="navbar-nav navbar-align">
            @if ($area === 'app' && $person)
            @php $unread = \Illuminate\Support\Facades\DB::table('app_notifications')->where('user_id', $person->id)->whereNull('read_at')->count(); @endphp
            <li class="nav-item"><a class="nav-link" href="{{ route('app.notifications.index') }}" aria-label="Notifications, {{ $unread }} unread"><x-icon name="inbox" />@if ($unread)<span class="badge bg-danger ms-1">{{ $unread > 99 ? '99+' : $unread }}</span>@endif</a></li>
            @endif
            @if ($area === 'app' && $person && ($memberships = $person->memberships()->with('business')->get()->filter->business)->count() > 1)
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Switch business"><x-icon name="users" class="me-1" /><span class="d-none d-sm-inline">{{ $person->business()->name }}</span></a>
                <div class="dropdown-menu dropdown-menu-end">
                    @foreach ($memberships as $m)
                        <form method="POST" action="{{ route('app.team.switch') }}">@csrf<input type="hidden" name="business_id" value="{{ $m->business_id }}">
                            <button class="dropdown-item {{ $m->business_id === $person->business()->id ? 'active' : '' }}" type="submit">{{ $m->business->name }}</button></form>
                    @endforeach
                </div>
            </li>
            @endif
            <li class="nav-item dropdown">
                <a class="nav-icon dropdown-toggle" href="#" id="colorModeDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Colour mode" data-color-mode-toggle>
                    <span data-color-mode-icon="light" hidden><x-icon name="sun" /></span>
                    <span data-color-mode-icon="dark" hidden><x-icon name="moon" /></span>
                    <span data-color-mode-icon="auto"><x-icon name="sun-moon" /></span>
                </a>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="colorModeDropdown">
                    <li><button type="button" class="dropdown-item" data-color-mode-value="light" aria-pressed="false"><x-icon name="sun" class="me-1" /> Light</button></li>
                    <li><button type="button" class="dropdown-item" data-color-mode-value="dark" aria-pressed="false"><x-icon name="moon" class="me-1" /> Dark</button></li>
                    <li><button type="button" class="dropdown-item" data-color-mode-value="auto" aria-pressed="false"><x-icon name="sun-moon" class="me-1" /> System</button></li>
                </ul>
            </li>
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">@if ($area === 'app' && $person?->avatar_key)<img src="{{ $person->avatarUrl() }}" alt="" class="rounded-circle me-1" style="width:28px;height:28px;object-fit:cover">@else<x-icon name="user" class="me-1" />@endif<span>{{ $person?->name }}</span></a>
                <div class="dropdown-menu dropdown-menu-end">
                    @if ($area === 'app')<a class="dropdown-item" href="{{ route('app.profile') }}"><x-icon name="user" class="me-1" /> Profile</a><div class="dropdown-divider"></div>@endif
                    <form method="POST" action="{{ route($area === 'admin' ? 'admin.logout' : 'logout') }}">@csrf
                        <button class="dropdown-item" type="submit"><x-icon name="log-out" class="me-1" /> Log out</button>
                    </form>
                </div>
            </li>
        </ul>
    </div>
</nav>
