@extends('layouts.dashboard', ['area' => 'app'])
@section('title', $customer->name)
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
@if (auth('web')->user()->businessRole() !== 'viewer')
<form method="POST" action="{{ route('app.customers.update', $customer) }}" class="row g-2 mb-3">@csrf @method('PUT')
  @foreach (['name' => 'Name', 'email' => 'Email', 'phone' => 'Phone', 'country' => 'Country code', 'tags' => 'Tags', 'notes' => 'Notes'] as $f => $l)<div class="col-md-4"><label class="form-label" for="{{ $f }}">{{ $l }}</label><input class="form-control" id="{{ $f }}" name="{{ $f }}" value="{{ old($f, $customer->{$f}) }}" @required($f === 'name')></div>@endforeach
  <div><button class="btn btn-primary">Save</button></div></form>
@else<p>{{ $customer->email }} {{ $customer->phone }}</p>@endif
<p><strong>{{ $orders->count() }}</strong> orders. Total paid: @forelse ($spent as $cur => $sum)<strong>{{ $cur }} {{ number_format($sum / 100, 2) }}</strong> @empty<strong>nothing yet</strong>@endforelse</p>
<p><a class="btn btn-sm btn-outline-secondary" href="{{ route('app.customers.downloads', $customer) }}">Download history</a></p>
<h2 class="h6">Orders</h2>@forelse ($orders as $o)<p><a href="{{ route('app.orders.show', $o) }}">{{ $o->reference }}</a> &middot; {{ $o->currency }} {{ number_format($o->total_minor / 100, 2) }} &middot; {{ str_replace('_', ' ', $o->status) }}</p>@empty<p>No orders yet.</p>@endforelse
@if (auth('web')->user()->canManageProducts())
<form method="POST" action="{{ route('app.customers.destroy', $customer) }}" onsubmit="return confirm('Remove this customer’s details? This cannot be undone.')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete customer details</button></form>
@endif
</div></div>
@endsection
