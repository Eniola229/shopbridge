{{-- Platforms outside the current plan. --}}
@php
  $lockedFor = auth('web')->user()->business()->id;
  $lockedNames = array_filter(\App\Services\Channels\Channels::NAMES, fn ($key) => app(\App\Services\PlanLimits::class)->platformBlock($lockedFor, $key) !== null, ARRAY_FILTER_USE_KEY);
@endphp
@if ($lockedNames)
<div class="alert alert-warning small"><x-icon name="lock" /> Locked on your plan: {{ implode(', ', $lockedNames) }}. @if (auth('web')->user()->isBusinessOwner())<a class="alert-link" href="{{ route('app.billing.plans') }}">Upgrade plan</a>@else Ask the business owner to upgrade.@endif</div>
@endif
