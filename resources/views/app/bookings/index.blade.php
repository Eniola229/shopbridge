@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Bookings')
@section('content')
@if (auth('web')->user()->canManageProducts())<div class="d-grid d-sm-flex justify-content-sm-end mb-3"><a class="btn btn-primary btn-lg" href="{{ route('app.bookable.create') }}">Add booking</a></div>@endif
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<p><a href="{{ route('app.bookable.index') }}">Bookable items</a> &middot; <a href="{{ route('app.bookings.calendar') }}">Calendar</a></p>
@if (auth('web')->user()->businessRole() !== 'viewer' && $items->isNotEmpty())
<div class="card mb-3"><div class="card-body"><h2 class="h6">New booking</h2>
<form method="POST" action="{{ route('app.bookings.store') }}" class="row g-2">@csrf
  <div class="col-md-4"><select class="form-select" name="bookable_item_id" aria-label="Item">@foreach ($items as $i)<option value="{{ $i->id }}" @selected(old('bookable_item_id') === $i->id)>{{ $i->name }} ({{ $i->timezone }})</option>@endforeach</select></div>
  <div class="col-md-2"><input class="form-control" type="date" name="date" value="{{ old('date') }}" required aria-label="Date"></div>
  <div class="col-md-2"><input class="form-control" type="time" name="time" value="{{ old('time') }}" required aria-label="Start time"></div>
  <div class="col-md-2"><input class="form-control" type="number" min="1" name="quantity" value="{{ old('quantity', 1) }}" aria-label="Quantity" placeholder="Quantity"></div>
  <div class="col-md-2"><input class="form-control" type="number" min="1" name="units" value="{{ old('units') }}" aria-label="Nights, rooms only" placeholder="Nights (rooms)"></div>
  <div class="col-md-4"><input class="form-control" name="customer_name" value="{{ old('customer_name') }}" required placeholder="Customer name" aria-label="Customer name"></div>
  <div class="col-md-3"><input class="form-control" type="email" name="customer_email" value="{{ old('customer_email') }}" placeholder="Email" aria-label="Email"></div>
  <div class="col-md-3"><input class="form-control" name="customer_phone" value="{{ old('customer_phone') }}" placeholder="Phone" aria-label="Phone"></div>
  <div class="col-md-2 d-grid"><button class="btn btn-primary">Book</button></div>
</form></div></div>
@endif
<div class="card"><div class="card-body">
<form method="GET" class="d-flex gap-2 flex-wrap mb-3">
  <input class="form-control w-auto" name="q" value="{{ request('q') }}" placeholder="Reference or customer" aria-label="Search">
  <select class="form-select w-auto" name="status" aria-label="Status"><option value="">All statuses</option>@foreach (array_keys(\App\Models\Booking::FLOW) as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
  <select class="form-select w-auto" name="item" aria-label="Item"><option value="">All items</option>@foreach ($items as $i)<option value="{{ $i->id }}" @selected(request('item') === $i->id)>{{ $i->name }}</option>@endforeach</select>
  <input class="form-control w-auto" type="date" name="from" value="{{ request('from') }}" aria-label="From">
  <input class="form-control w-auto" type="date" name="to" value="{{ request('to') }}" aria-label="To">
  <button class="btn btn-outline-primary">Search</button>
  @if (auth('web')->user()->canManageProducts())<a class="btn btn-outline-secondary" href="{{ route('app.bookings.export', request()->query()) }}">Export CSV</a>@endif
</form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Booking</th><th>Item</th><th>When</th><th>Customer</th><th>Qty</th><th>Amount</th><th>Status</th><th></th></tr></thead><tbody>
@forelse ($bookings as $b)
<tr><td>{{ $b->reference }}</td><td>{{ $b->item->name }}</td><td>{{ $b->localStart()->format('j M Y H:i') }}<div class="small text-body-secondary">{{ $b->item->timezone }}</div></td>
  <td>{{ $b->customer_name }}<div class="small">{{ $b->customer_email }} {{ $b->customer_phone }}</div></td><td>{{ $b->quantity }}</td>
  <td>{{ $b->amount_minor ? $b->currency.' '.number_format($b->amount_minor / 100, 2) : 'Free' }}</td><td><span class="badge text-bg-secondary">{{ ucfirst($b->status) }}</span></td>
  <td>@if (auth('web')->user()->businessRole() !== 'viewer')<div class="d-flex gap-1">@foreach (\App\Models\Booking::FLOW[$b->status] as $s)<form method="POST" action="{{ route('app.bookings.status', $b) }}">@csrf<input type="hidden" name="status" value="{{ $s }}"><button class="btn btn-sm btn-outline-primary">{{ ['confirmed' => 'Confirm', 'completed' => 'Complete', 'cancelled' => 'Cancel'][$s] }}</button></form>@endforeach</div>@endif</td></tr>
@empty<tr><td colspan="8">No bookings found. @if (auth('web')->user()->canManageProducts())<a href="{{ route('app.bookable.create') }}">Add booking</a>@endif</td></tr>@endforelse
</tbody></table></div>{{ $bookings->links() }}
</div></div>
@endsection
