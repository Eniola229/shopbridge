@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Orders')
@section('content')
<div class="card"><div class="card-body">
<form method="GET" class="d-flex gap-2 flex-wrap mb-3">
  <input class="form-control w-auto" name="q" value="{{ request('q') }}" placeholder="Reference or customer" aria-label="Reference or customer">
  <select class="form-select w-auto" name="status" aria-label="Status"><option value="">All statuses</option>@foreach (array_keys(\App\Models\Order::FLOW) as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst(str_replace('_', ' ', $s)) }}</option>@endforeach</select>
  <input class="form-control w-auto" type="date" name="from" value="{{ request('from') }}" aria-label="From date">
  <input class="form-control w-auto" type="date" name="to" value="{{ request('to') }}" aria-label="To date">
  <button class="btn btn-outline-primary">Search</button>
  @if (auth('web')->user()->canManageProducts())<a class="btn btn-outline-secondary" href="{{ route('app.orders.export', request()->query()) }}">Export CSV</a>@endif
  @if (auth('web')->user()->businessRole() !== 'viewer')<a class="btn btn-primary ms-auto" href="{{ route('app.orders.create') }}">New order</a>@endif
</form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Order</th><th>Date</th><th>Customer</th><th>Total</th><th>Status</th></tr></thead><tbody>
@forelse ($orders as $o)<tr><td><a href="{{ route('app.orders.show', $o) }}">{{ $o->reference }}</a></td><td>{{ $o->created_at->format('j M Y') }}</td><td>{{ $o->customer->name }}</td><td>{{ $o->currency }} {{ number_format($o->total_minor / 100, 2) }}</td><td><span class="badge text-bg-secondary">{{ ucfirst(str_replace('_', ' ', $o->status)) }}</span></td></tr>
@empty<tr><td colspan="5">No orders found.</td></tr>@endforelse
</tbody></table></div>{{ $orders->links() }}
</div></div>
@endsection
