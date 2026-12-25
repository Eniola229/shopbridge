@extends('layouts.dashboard', ['area' => 'app'])
@section('title', $current ? 'Your plan' : 'Choose your plan')
@section('content')
<link rel="stylesheet" href="{{ asset('css/pricing.css') }}?v=3">
@if ($current)<div class="alert alert-info"><span>You are on <strong>{{ $current->name }}</strong>@if ($sub && $sub->plan_id === $current->id && in_array($sub->status, \App\Models\Subscription::LIVE, true)), billed {{ $sub->interval === 'year' ? 'yearly' : 'monthly' }}@endif.@if ($sub?->current_period_end) Current period ends {{ $sub->current_period_end->format('j F Y') }}.@endif</span></div>
@else<p>Choose a plan to start using your account. You pay securely on Bachs, in US dollars.</p>@endif
@if ($sub && $owner && $sub->bachs_customer_id)<form method="POST" action="{{ route('app.billing.portal') }}" class="mb-3">@csrf<button class="btn btn-outline-primary">Manage billing</button></form>@endif
@if (! $owner)<p class="alert alert-warning">Only the business owner can choose a plan.</p>@endif
<div class="sp" data-pricing data-interval="{{ $interval }}">
  @include('partials.pricing-switch')
  @include('partials.plan-cards', ['mode' => 'billing'])
  @include('partials.compare', ['mode' => 'billing'])
</div>
@include('app.billing.history')
@endsection
@push('scripts')<script src="{{ asset('js/pricing.js') }}?v=2" defer></script>@endpush
