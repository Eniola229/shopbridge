@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', $plan->exists ? 'Edit '.$plan->name : 'New plan')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
<form method="POST" action="{{ $plan->exists ? route('admin.plans.update', $plan) : route('admin.plans.store') }}">@csrf @if ($plan->exists) @method('PUT') @endif
  @foreach (['name' => 'Name', 'badge' => 'Badge', 'description' => 'Description'] as $f => $label)
    <label class="form-label" for="{{ $f }}">{{ $label }}</label><input class="form-control mb-2" id="{{ $f }}" name="{{ $f }}" value="{{ old($f, $plan->$f) }}" @required($f === 'name')>
  @endforeach
  <label class="form-label" for="price">Monthly price (USD)</label><input class="form-control mb-2" id="price" type="number" step="0.01" min="0" name="price" required value="{{ old('price', $plan->exists ? $plan->monthly_minor / 100 : '') }}">
  <label class="form-label" for="yearly">Yearly discount percent</label><input class="form-control mb-2" id="yearly" type="number" min="0" max="90" name="yearly_discount" required value="{{ old('yearly_discount', $plan->yearly_discount) }}">
  <label class="form-label" for="trial">Free trial days (0 for none; card required)</label><input class="form-control mb-2" id="trial" type="number" min="0" max="90" name="trial_days" required value="{{ old('trial_days', $plan->trial_days ?? 0) }}">
  <div class="row g-2 mb-2">
    <div class="col-6"><label class="form-label" for="dt">Discount</label><select class="form-select" id="dt" name="discount_type"><option value="">None</option><option value="percent" @selected(old('discount_type', $plan->discount_type) === 'percent')>Percent</option><option value="fixed" @selected(old('discount_type', $plan->discount_type) === 'fixed')>Dollars off</option></select></div>
    <div class="col-6"><label class="form-label" for="dv">Amount</label><input class="form-control" id="dv" type="number" step="0.01" min="0" name="discount_value" value="{{ old('discount_value', $plan->discount_type === 'fixed' ? $plan->discount_value / 100 : $plan->discount_value) }}"></div>
    <div class="col-6"><label class="form-label" for="df">From</label><input class="form-control" id="df" type="date" name="discount_from" value="{{ old('discount_from', $plan->discount_from?->format('Y-m-d')) }}"></div>
    <div class="col-6"><label class="form-label" for="dto">To</label><input class="form-control" id="dto" type="date" name="discount_to" value="{{ old('discount_to', $plan->discount_to?->format('Y-m-d')) }}"></div>
  </div>
  <label class="form-label" for="sort">Order</label><input class="form-control mb-2" id="sort" type="number" min="0" name="sort" required value="{{ old('sort', $plan->sort ?? 0) }}">
  <label class="form-label" for="items">Pricing page lines (one per line)</label><textarea class="form-control mb-3" id="items" name="items" rows="6">{{ old('items', implode("\n", $plan->items ?? [])) }}</textarea>
  <p><a href="{{ route('admin.features.index') }}">What this plan includes is set under Features.</a></p>
  <label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="active" value="1" @checked(old('active', $plan->active))> <span class="form-check-label">Shown and available</span></label>
  <button class="btn btn-primary">Save plan</button>
</form>
</div></div>
@if ($worst)
<div class="card"><div class="card-body"><h2 class="h6">Worst-case AI cost per account each month</h2>
  <p>Plan price: USD {{ number_format($plan->monthly_minor / 100, 2) }}</p>
  @php $total = 0; @endphp
  @foreach ($worst as $r)
    @php $total += $r['unlimited'] ? 0 : $r['quota'] * $r['price']; @endphp
    <div>{{ $r['label'] }}: @if ($r['unlimited'])no limit set, so the cost has no ceiling@elseif (! $r['price'])no priced model yet@else{{ $r['quota'] }} {{ $r['unit'] }} at USD {{ $r['price'] }} = USD {{ number_format($r['quota'] * $r['price'], 2) }}@endif</div>
  @endforeach
  <p class="mb-0 mt-2"><strong>Pictures and video together: USD {{ number_format($total, 2) }}</strong>. Chat, voice and joining scenes are extra and are held by the <a href="{{ route('admin.ai.index') }}">spending caps</a>.</p>
</div></div>
@endif
@endsection
