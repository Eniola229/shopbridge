{{-- Month / year switch. The links work without JavaScript; pricing.js makes them instant. --}}
@php
  $savings = $plans->where('monthly_minor', '>', 0)->map(fn ($p) => app(\App\Services\Billing\Pricing::class)->display($p)['year']['percent']);
  $best = $savings->max();
@endphp
<div class="sp-switch-row">
  <div class="sp-switch" role="group" aria-label="Billing period">
    <a href="{{ request()->fullUrlWithQuery(['interval' => 'month']) }}" data-set-interval="month" @if ($interval === 'month') aria-current="true" @endif>Monthly</a>
    <a href="{{ request()->fullUrlWithQuery(['interval' => 'year']) }}" data-set-interval="year" @if ($interval === 'year') aria-current="true" @endif>Yearly @if ($best)<span class="sp-pill">Save {{ $savings->min() < $best ? 'up to ' : '' }}{{ $best }}%</span>@endif</a>
  </div>
</div>
@include('partials.local-prices')
