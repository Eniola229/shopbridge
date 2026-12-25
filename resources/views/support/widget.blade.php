@php
    // Initials of the support team, shown at the top of the pop-up.
    $team = \Illuminate\Support\Facades\Cache::remember('support.team', 600, fn () => \App\Models\Admin::orderBy('name')->get()
        ->filter(fn ($a) => ! $a->isSuspended() && $a->hasPermission('support.manage'))->take(3)
        ->map(fn ($a) => mb_strtoupper(mb_substr($a->name, 0, 1)))->values()->all());
    $first = \Illuminate\Support\Str::before(trim((string) auth('web')->user()?->name), ' ');
    $help = config('marketing.faq') ?? (require resource_path('content/marketing.php'))['faq'] ?? [];
@endphp
<link rel="stylesheet" href="{{ asset('css/support.css') }}?v=5">
<div id="sp" data-base="{{ url('app/support') }}" data-name="{{ $first }}" data-team="{{ json_encode($team) }}" data-help="{{ json_encode($help) }}" data-topics="{{ json_encode(config('support.topics', [])) }}"></div>
<script src="{{ asset('js/uploader.js') }}" defer></script>
<script src="{{ asset('js/support-chat.js') }}?v=5" defer></script>
<script src="{{ asset('js/support.js') }}?v=5" defer></script>
