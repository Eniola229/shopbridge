@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Discount codes')
@section('content')
@php $manage = auth('web')->user()->canManageProducts(); @endphp
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@if ($manage)
<div class="card"><div class="card-body"><form method="POST" action="{{ route('app.discounts.store') }}" class="row g-3">@csrf
  <div class="col-md-3"><label class="form-label" for="code">Code</label><input class="form-control" id="code" name="code" value="{{ old('code') }}" maxlength="40" required></div>
  <div class="col-md-3"><label class="form-label" for="type">Type</label><select class="form-select" id="type" name="type"><option value="percent">Percent off</option><option value="shipping" @selected(old('type') === 'shipping')>Free delivery</option><option value="fixed" @selected(old('type') === 'fixed')>Fixed amount off ({{ $currency }})</option></select></div>
  <div class="col-md-3"><label class="form-label" for="value">Value</label><input class="form-control" id="value" name="value" type="number" step="0.01" min="0" value="{{ old('value') }}"><div class="form-text">Leave empty for free delivery.</div></div>
  <div class="col-md-3"><label class="form-label" for="minimum">Smallest order (optional)</label><input class="form-control" id="minimum" name="minimum" type="number" step="0.01" min="0" value="{{ old('minimum') }}"></div>
  <div class="col-md-3"><label class="form-label" for="max_uses">Total uses (optional)</label><input class="form-control" id="max_uses" name="max_uses" type="number" min="1" value="{{ old('max_uses') }}"></div>
  <div class="col-md-3"><label class="form-label" for="starts_on">Starts (optional)</label><input class="form-control" id="starts_on" name="starts_on" type="date" value="{{ old('starts_on') }}"></div>
  <div class="col-md-3"><label class="form-label" for="ends_on">Ends (optional)</label><input class="form-control" id="ends_on" name="ends_on" type="date" value="{{ old('ends_on') }}"></div>
  <div class="col-md-3 d-grid align-self-end"><button class="btn btn-primary">Add code</button></div>
</form></div></div>
@endif
<div class="card"><div class="card-body"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Code</th><th>Off</th><th>Used</th><th>Ends</th><th>State</th><th></th></tr></thead><tbody>
@forelse ($discounts as $d)<tr><td>{{ $d->code }}</td><td>{{ $d->type === 'shipping' ? 'Free delivery' : ($d->type === 'percent' ? $d->value.'%' : $currency.' '.number_format($d->value / 100, 2)) }}</td><td>{{ $d->used }}{{ $d->max_uses ? ' of '.$d->max_uses : '' }}</td><td>{{ $d->ends_on?->format('j M Y') ?: 'No end' }}</td><td>{{ $d->active ? 'On' : 'Off' }}</td>
<td class="text-end">@if ($manage)<form class="d-inline" method="POST" action="{{ route('app.discounts.toggle', $d) }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $d->active ? 'Turn off' : 'Turn on' }}</button></form>
<form class="d-inline" method="POST" action="{{ route('app.discounts.destroy', $d) }}" onsubmit="return confirm('Delete this code?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>@endif</td></tr>
@empty<tr><td colspan="6">No discount codes yet.</td></tr>@endforelse
</tbody></table></div>{{ $discounts->links() }}</div></div>
@endsection
