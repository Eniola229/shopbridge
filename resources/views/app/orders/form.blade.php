@extends('layouts.dashboard', ['area' => 'app'])
@section('title', $order ? 'Edit '.$order->reference : 'New order')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
@if (! $order && $customers->isEmpty())<x-empty title="Add a customer first" text="An order needs someone to buy it."><a class="btn btn-primary" href="{{ route('app.customers.index') }}">Go to customers</a></x-empty>
@else
<form method="POST" action="{{ $order ? route('app.orders.update', $order) : route('app.orders.store') }}">@csrf @if ($order) @method('PUT') @endif
  @unless ($order)
  <label class="form-label" for="c">Customer</label>
  <select class="form-select mb-3" id="c" name="customer_id" required>@foreach ($customers as $c)<option value="{{ $c->id }}" @selected(old('customer_id') === $c->id)>{{ $c->name }}</option>@endforeach</select>
  @endunless
  @unless ($order)
    @php $other = \App\Services\Commerce\Selling::currencies(auth('web')->user()->business()); @endphp
    @if ($other)<label class="form-label" for="currency">Currency</label><select class="form-select mb-3" id="currency" name="currency"><option value="">{{ auth('web')->user()->business()->currency }} (prices below)</option>@foreach (array_keys($other) as $c)<option value="{{ $c }}" @selected(old('currency') === $c)>{{ $c }}</option>@endforeach</select>@endif
  @endunless
  @php $lines = $order ? $order->items->values() : collect(); @endphp
  @for ($i = 0; $i < max(8, $lines->count() + 3); $i++)
  @php
    $line = $lines->get($i);
    $chosen = old("items.$i.choice", $line ? $line->product_id.($line->variant_key ? '|'.$line->variant_key : '') : '');
  @endphp
  <div class="row g-2 mb-2">
    <div class="col-8"><select class="form-select" name="items[{{ $i }}][choice]" aria-label="Product"><option value="">Choose a product</option>
      @foreach ($products as $p)
        @forelse ($p->variants ?? [] as $v)
          @php $key = \App\Services\InventoryService::key($v); $left = $v['stock'] ?? $p->stock; @endphp
          <option value="{{ $p->id }}|{{ $key }}" @selected($chosen === $p->id.'|'.$key)>{{ $p->name }}, {{ $v['name'] }}: {{ number_format(($v['price_minor'] ?? $p->price_minor) / 100, 2) }}{{ $left === null ? '' : ' ('.$left.' left)' }}</option>
        @empty
          <option value="{{ $p->id }}" @selected($chosen === $p->id)>{{ $p->name }}: {{ number_format($p->price_minor / 100, 2) }}{{ ($n = $p->availableStock()) === null ? '' : ' ('.$n.' left)' }}</option>
        @endforelse
      @endforeach
    </select></div>
    <div class="col-4"><input class="form-control" type="number" min="1" name="items[{{ $i }}][quantity]" value="{{ old("items.$i.quantity", $line?->quantity) }}" placeholder="Qty" aria-label="Quantity"></div>
  </div>
  @endfor
  @if ($zones)
  @php $chosen = old('delivery_zone', $order ? ($order->delivery_zone ?? 'none') : ''); @endphp
  <label class="form-label mt-2" for="delivery_zone">Delivery</label><select class="form-select" id="delivery_zone" name="delivery_zone"><option value="">Choose by the customer's country</option><option value="none" @selected($chosen === 'none')>No delivery fee</option>@foreach ($zones as $z)<option value="{{ $z['name'] }}" @selected($chosen === $z['name'])>{{ $z['name'] }} ({{ number_format($z['fee_minor'] / 100, 2) }})</option>@endforeach</select>
  @endif
  <label class="form-label mt-2" for="discount_code">Discount code (optional)</label><input class="form-control mb-3" id="discount_code" name="discount_code" maxlength="40" value="{{ old('discount_code', $order?->discount_code) }}">
  <textarea class="form-control mb-2" name="note" placeholder="Internal note" aria-label="Internal note">{{ old('note', $order?->note) }}</textarea>
  @unless ($order)<label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="notify" value="1" checked><span class="form-check-label">Email the customer about this order</span></label>@endunless
  <button class="btn btn-primary">{{ $order ? 'Save changes' : 'Create order' }}</button>
</form>
@endif
</div></div>
@endsection
