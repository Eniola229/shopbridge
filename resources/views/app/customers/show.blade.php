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
@unless ($crm)
<h2 class="h6 mt-3">Activity</h2>
@forelse ($timeline as [$at, $what, $link])<p class="mb-1"><span class="text-body-secondary">{{ $at?->format('j M Y') }}</span> &middot; @if ($link)<a href="{{ $link }}">{{ $what }}</a>@else{{ $what }}@endif</p>@empty<p>No activity yet.</p>@endforelse
@endunless
@if (auth('web')->user()->businessRole() !== 'viewer')
<h2 class="h6 mt-3">Marketing</h2>
<p>{{ $customer->marketing_opt_out_at ? 'Opted out of messages.' : ($customer->marketing_consent_at ? 'Agreed to marketing.' : 'Has not agreed to marketing.') }} Loyalty points: {{ $customer->points }}. @if ($customer->referral_code) Referral code: <strong>{{ $customer->referral_code }}</strong>@endif</p>
<div class="d-flex flex-wrap gap-2 mb-3">
@foreach (['consent' => 'Customer agreed to marketing', 'optout' => 'Stop messaging', 'referral' => 'Make referral code'] as $action => $label)
<form method="POST" action="{{ route('app.growth.customer', $customer->id) }}">@csrf<input type="hidden" name="action" value="{{ $action }}"><button class="btn btn-sm btn-outline-secondary">{{ $label }}</button></form>
@endforeach
<form method="POST" action="{{ route('app.growth.customer', $customer->id) }}" class="d-flex gap-2">@csrf<input type="hidden" name="action" value="alert"><select class="form-select form-select-sm" name="product_id" aria-label="Product">@foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select><button class="btn btn-sm btn-outline-secondary text-nowrap">Tell when back in stock</button></form>
</div>
@endif
@if (auth('web')->user()->canManageProducts())
<form method="POST" action="{{ route('app.customers.destroy', $customer) }}" onsubmit="return confirm('Remove this customer’s details? This cannot be undone.')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete customer details</button></form>
@endif
</div></div>
@endsection
