@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Coupons')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card mb-3"><div class="card-body"><form method="POST" action="{{ route('admin.coupons.store') }}" class="row g-2">@csrf
  <div class="col-md-3"><input class="form-control" name="code" required placeholder="Code" aria-label="Code" value="{{ old('code') }}"></div>
  <div class="col-md-2"><select class="form-select" name="type" aria-label="Type"><option value="percent">Percent off</option><option value="fixed">Dollars off</option></select></div>
  <div class="col-md-2"><input class="form-control" type="number" step="0.01" name="value" required placeholder="Amount" aria-label="Amount"></div>
  <div class="col-md-3"><select class="form-select" name="duration" aria-label="Lasts"><option value="once">First payment only</option><option value="repeating">A number of payments</option><option value="forever">Forever</option></select></div>
  <div class="col-md-2"><input class="form-control" type="number" min="1" name="periods" placeholder="How many" aria-label="Number of payments"></div>
  <div class="col-md-3"><input class="form-control" type="date" name="starts_at" aria-label="Starts"></div>
  <div class="col-md-3"><input class="form-control" type="date" name="ends_at" aria-label="Ends"></div>
  <div class="col-md-2"><input class="form-control" type="number" min="1" name="max_redemptions" placeholder="Max uses" aria-label="Maximum uses"></div>
  <div class="col-md-2"><select class="form-select" name="plan_id" aria-label="Plan"><option value="">Any plan</option>@foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
  <div class="col-md-2 d-grid"><button class="btn btn-primary">Create</button></div>
</form></div></div>
<div class="card"><div class="card-body">
@forelse ($coupons as $c)
  <div class="d-flex gap-3 border-top py-2 align-items-center"><strong>{{ $c->code }}</strong><span class="flex-grow-1">{{ $c->type === 'percent' ? $c->value.'%' : '$'.number_format($c->value / 100, 2) }} off, {{ $c->duration }} &middot; used {{ $c->redeemed }}{{ $c->max_redemptions ? ' of '.$c->max_redemptions : '' }}</span>
  <form method="POST" action="{{ route('admin.coupons.toggle', $c) }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $c->active ? 'Switch off' : 'Switch on' }}</button></form></div>
@empty<p>No coupons yet.</p>@endforelse
{{ $coupons->links() }}
</div></div>
@endsection
