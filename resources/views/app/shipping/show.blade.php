@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Shipping '.$order->reference)
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<p><a href="{{ route('app.orders.show', $order) }}">Back to the order</a></p>
@foreach ($shipments as $s)
<div class="card mb-2"><div class="card-body d-flex flex-wrap gap-2 align-items-center">
  <div class="flex-grow-1"><strong>{{ $s->courier }}</strong> {{ $s->tracking_number }} @if ($s->tracking_url)<a href="{{ $s->tracking_url }}" rel="noopener" target="_blank">Track</a>@endif @if ($s->label_url)<a class="ms-2" href="{{ route('app.shipping.document', $s) }}">Label</a>@endif</div>
  @if ($s->provider === 'easyship' && $s->status === 'pending' && $s->provider_ref)<form method="POST" action="{{ route('app.shipping.label', $s) }}">@csrf<button class="btn btn-primary">Buy label</button></form>@endif
  <form method="POST" action="{{ route('app.shipping.update', $s) }}" class="d-flex gap-2">@csrf<input class="form-control" name="tracking_number" placeholder="Tracking number" aria-label="Tracking number"><select class="form-select" name="status" aria-label="Status">@foreach (\App\Models\Shipment::STATUSES as $k => $v)<option value="{{ $k }}" @selected($s->status === $k)>{{ $v }}</option>@endforeach</select><button class="btn btn-outline-primary">Update</button></form>
</div></div>
@endforeach
<div class="card mb-3"><div class="card-body"><h2 class="h6">Get carrier rates</h2>
@if ($carriers->isEmpty())<p>Connect a carrier under Accounts, or record the shipment yourself below.</p>@else
<form method="POST" action="{{ route('app.shipping.quote', $order) }}" class="row g-2">@csrf
  @include('app.shipping.fields', ['p' => 'to', 'values' => []])
  @foreach (['weight' => 'Weight (kg)', 'length' => 'Length (cm)', 'width' => 'Width (cm)', 'height' => 'Height (cm)'] as $f => $label)<div class="col-md-3"><input class="form-control" type="number" step="0.01" name="{{ $f }}" value="{{ old($f) }}" placeholder="{{ $label }}" aria-label="{{ $label }}" required></div>@endforeach
  <div class="col-md-4"><select class="form-select" name="connection" aria-label="Carrier">@foreach ($carriers as $c)<option value="{{ $c->id }}">{{ \App\Services\Shipping\Carriers::NAMES[$c->provider] }}</option>@endforeach</select></div>
  <div class="col-md-2"><button class="btn btn-primary">Get rates</button></div>
</form>@endif
@if ($quote)
<form method="POST" action="{{ route('app.shipping.store', $order) }}" class="mt-3" onsubmit="return confirm('Use this rate? The carrier charges your balance now.')">@csrf<input type="hidden" name="quote" value="{{ $quote['id'] }}">
  @forelse ($quote['rates'] as $r)<label class="form-check"><input class="form-check-input" type="radio" name="rate" value="{{ $r['id'] }}" required> <span class="form-check-label">{{ $r['courier'] }}: {{ $r['currency'] }} {{ number_format($r['cost_minor'] / 100, 2) }}</span></label>@empty<p>No couriers cover this route.</p>@endforelse
  <button class="btn btn-primary btn-sm">Use this rate</button></form>
@endif
</div></div>
<div class="card mb-3"><div class="card-body"><h2 class="h6">Record a shipment yourself (also local delivery and pickup)</h2>
<form method="POST" action="{{ route('app.shipping.store', $order) }}" class="row g-2">@csrf
  <div class="col-md-4"><input class="form-control" name="courier" placeholder="Courier, rider or pickup" aria-label="Courier" required></div>
  <div class="col-md-3"><input class="form-control" name="tracking_number" placeholder="Tracking number" aria-label="Tracking number"></div>
  <div class="col-md-3"><input class="form-control" type="url" name="tracking_url" placeholder="Tracking link" aria-label="Tracking link"></div>
  <div class="col-md-2"><button class="btn btn-outline-primary">Save</button></div>
</form></div></div>
<div class="card"><div class="card-body"><h2 class="h6">Your pickup address and fallback fee</h2>
<form method="POST" action="{{ route('app.shipping.settings') }}" class="row g-2">@csrf
  @include('app.shipping.fields', ['p' => 'from', 'values' => $settings['from'] ?? []])
  <div class="col-md-3"><input class="form-control" type="number" step="0.01" name="flat" value="{{ $settings['flat'] ?? '' }}" placeholder="Flat fee if carriers fail" aria-label="Flat fee"></div>
  <div class="col-md-2"><button class="btn btn-outline-primary">Save</button></div>
</form></div></div>
@endsection
