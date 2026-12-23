@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'New order')
@section('content')
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
@if ($customers->isEmpty())<p class="mb-0">Add a customer first. <a href="{{ route('app.customers.index') }}">Go to customers</a></p>@else
<form method="POST" action="{{ route('app.orders.store') }}">@csrf
<label class="form-label" for="c">Customer</label><select class="form-select mb-3" id="c" name="customer_id" required>@foreach ($customers as $c)<option value="{{ $c->id }}" @selected(old('customer_id') === $c->id)>{{ $c->name }}</option>@endforeach</select>
@for ($i = 0; $i < 5; $i++)<div class="row g-2 mb-2"><div class="col-8"><select class="form-select" name="items[{{ $i }}][product_id]" aria-label="Product"><option value="">Choose a product</option>@foreach ($products as $p)<option value="{{ $p->id }}" @selected(old("items.$i.product_id") === $p->id)>{{ $p->name }}@if ($p->stock !== null) ({{ $p->stock }} left)@endif</option>@endforeach</select></div><div class="col-4"><input class="form-control" type="number" min="1" name="items[{{ $i }}][quantity]" value="{{ old("items.$i.quantity") }}" placeholder="Qty" aria-label="Quantity"></div></div>@endfor
<textarea class="form-control my-2" name="note" placeholder="Internal note" aria-label="Internal note">{{ old('note') }}</textarea><button class="btn btn-primary">Create order</button></form>@endif
</div></div>
@endsection
