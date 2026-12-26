@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Wholesale')
@section('content')
@if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
@if (session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card mb-3"><div class="card-body">
  <p>Give a lower unit price from a minimum quantity. Leave the price empty to switch it off for a product.
    "Approved only" prices apply to orders you make and to chat orders from approved customers, not to the public store page.</p>
  <form method="GET" class="d-flex gap-2 mb-3"><input class="form-control w-auto" name="q" value="{{ request('q') }}" placeholder="Search products" aria-label="Search products"><button class="btn btn-outline-primary">Search</button></form>
  @forelse ($products as $p)
    <form method="POST" action="{{ route('app.wholesale.product', $p) }}" class="row g-2 align-items-center mb-2">@csrf
      <div class="col-md-4">{{ $p->name }} <span class="text-body-secondary small">{{ $p->currency }} {{ number_format($p->price_minor / 100, 2) }}</span></div>
      <div class="col-4 col-md-2"><input class="form-control" type="number" step="0.01" min="0.01" name="price" value="{{ $p->wholesale_price_minor === null ? '' : number_format($p->wholesale_price_minor / 100, 2, '.', '') }}" placeholder="Unit price" aria-label="Wholesale price for {{ $p->name }}"></div>
      <div class="col-4 col-md-2"><input class="form-control" type="number" min="2" name="min_qty" value="{{ $p->wholesale_min_qty }}" placeholder="From qty" aria-label="Minimum quantity for {{ $p->name }}"></div>
      <div class="col-4 col-md-2"><label class="form-check"><input class="form-check-input" type="checkbox" name="approved_only" value="1" @checked($p->wholesale_approved_only)> <span class="form-check-label">Approved only</span></label></div>
      <div class="col-md-2"><button class="btn btn-outline-primary btn-sm">Save</button></div>
    </form>
  @empty<p>No products yet.</p>@endforelse
  {{ $products->links() }}
</div></div>
<div class="card"><div class="card-body">
  <h2 class="h6">Approved wholesale customers</h2>
  <form method="POST" action="{{ route('app.wholesale.approve') }}" class="d-flex gap-2 mb-3">@csrf<input class="form-control w-auto" type="email" name="email" placeholder="Customer email" aria-label="Customer email" required><button class="btn btn-primary">Approve</button></form>
  @forelse ($buyers as $b)
    <form method="POST" action="{{ route('app.wholesale.remove', $b) }}" class="d-flex gap-2 mb-1">@csrf @method('DELETE')<span>{{ $b->name }} ({{ $b->email }})</span><button class="btn btn-outline-danger btn-sm">Remove</button></form>
  @empty<p>None yet.</p>@endforelse
</div></div>
@endsection
