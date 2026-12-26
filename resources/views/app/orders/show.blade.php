@extends('layouts.dashboard', ['area' => 'app'])
@section('title', $order->reference)
@section('content')
<div class="d-flex flex-wrap gap-2 mb-2">
  <a class="btn btn-sm btn-outline-primary" href="{{ route('app.shipping.show', $order) }}">Shipping</a>
  @if ($order->status === 'pending_payment' && ! $order->pay_token)<form method="POST" action="{{ route('app.orders.paylink', $order) }}">@csrf<button class="btn btn-sm btn-outline-primary">Create payment link</button></form>@endif
</div>
@if ($order->pay_token && $order->status === 'pending_payment')<p>Payment link: <a class="text-break" href="{{ route('pay.show', $order->pay_token) }}">{{ route('pay.show', $order->pay_token) }}</a></p>@endif
@foreach (\App\Models\Payment::where('order_id', $order->id)->where('status', '!=', 'pending')->get() as $pay)<p class="{{ $pay->status === 'review' ? 'alert alert-warning' : 'small' }}">{{ ucfirst($pay->provider) }} {{ $pay->currency }} {{ number_format($pay->amount_minor / 100, 2) }}: {{ $pay->status === 'paid' ? 'paid' : 'money arrived but does not match this order. Check it in your provider.' }}</p>@endforeach
@php
  $user = auth('web')->user(); $act = $user->businessRole() !== 'viewer'; $manage = $user->canManageProducts();
  $money = fn ($v) => $order->currency.' '.number_format($v / 100, 2);
@endphp
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
  <p><a href="{{ route('app.customers.show', $order->customer) }}">{{ $order->customer->name }}</a> &middot; <span class="badge text-bg-secondary">{{ ucfirst(str_replace('_', ' ', $order->status)) }}</span></p>
  @php $places = \App\Services\Commerce\Locations::all($order->business_id); @endphp
  @if ($places->count() > 1)
    @php $from = $order->location_id ?? $places->firstWhere('is_main', true)?->id; @endphp
    @if ($act && in_array($order->status, ['pending_payment', 'paid', 'processing', 'ready_for_shipment'], true))
      <form method="POST" action="{{ route('app.orders.location', $order) }}" class="d-flex gap-2 flex-wrap align-items-center mb-3">@csrf
        <label class="small" for="location_id">Fulfil from</label>
        <select class="form-select form-select-sm w-auto" id="location_id" name="location_id">@foreach ($places as $l)<option value="{{ $l->id }}" @selected($from === $l->id)>{{ $l->name }}</option>@endforeach</select>
        <button class="btn btn-sm btn-outline-primary">Change</button></form>
    @else<p class="small">Fulfilled from {{ $places->firstWhere('id', $from)?->name }}</p>@endif
  @endif
  <div class="table-responsive"><table class="table"><thead><tr><th>Item</th><th>Quantity</th><th class="text-end">Amount</th></tr></thead><tbody>
  @foreach ($order->items as $i)<tr><td>{{ $i->name }}{{ $i->variant ? ', '.$i->variant : '' }}@foreach ($i->components ?? [] as $part)<div class="small text-body-secondary">{{ $part['quantity'] }} x {{ $part['name'] }}</div>@endforeach</td><td>{{ $i->quantity }}</td><td class="text-end">{{ $money($i->price_minor * $i->quantity) }}</td></tr>@endforeach
  </tbody><tfoot>
  @if ($order->discount_minor)<tr><td colspan="2">Discount ({{ $order->discount_code }})</td><td class="text-end">-{{ $money($order->discount_minor) }}</td></tr>@endif
  @if ($order->delivery_zone)<tr><td colspan="2">Delivery ({{ $order->delivery_zone }})</td><td class="text-end">{{ $order->shipping_minor ? $money($order->shipping_minor) : 'Free' }}</td></tr>@endif
  @if ($order->tax_minor)<tr><td colspan="2">{{ $order->tax_inclusive ? 'Includes tax' : 'Tax' }} ({{ (float) $order->tax_percent }}%)</td><td class="text-end">{{ $money($order->tax_minor) }}</td></tr>@endif
  <tr><th colspan="2">Total</th><th class="text-end">{{ $money($order->total_minor) }}</th></tr>
  @if ($order->gift_minor)<tr><td colspan="2">Paid by gift card</td><td class="text-end">-{{ $money($order->gift_minor) }}</td></tr>
  <tr><th colspan="2">{{ $order->status === 'pending_payment' ? 'Still to pay' : 'Paid another way' }}</th><th class="text-end">{{ $money($order->amountDue()) }}</th></tr>@endif
  </tfoot></table></div>
  @if ($act)
  @if ($order->status === 'pending_payment')<p><a class="btn btn-outline-secondary btn-sm" href="{{ route('app.orders.edit', $order) }}">Edit items</a></p>@endif
  <div class="d-flex gap-3 flex-wrap mb-3">
    @foreach (\App\Models\Order::FLOW[$order->status] as $s)
      @continue(in_array($s, ['paid', 'refunded'], true) && ! $manage)
      <form method="POST" action="{{ route('app.orders.status', $order) }}" @if (in_array($s, ['cancelled', 'refunded'], true)) onsubmit="return confirm('Mark this order {{ $s }}?')" @endif>@csrf
        <input type="hidden" name="status" value="{{ $s }}"><input type="hidden" name="notify" value="1">
        <button class="btn btn-outline-primary">Mark {{ str_replace('_', ' ', $s) }}</button></form>
    @endforeach
  </div>
  <p class="small text-body-secondary">The customer is emailed when the status changes, if they have an email address. Marking an order refunded does not send money back. Do that with your payment provider.</p>
  @if ($manage && $order->items->contains(fn ($i) => $i->type === 'digital' || collect($i->components)->contains('type', 'digital')) && in_array($order->status, ['paid', 'processing', 'ready_for_shipment', 'shipped', 'delivered'], true))
    <form method="POST" action="{{ route('app.orders.downloads', $order) }}" class="mb-3">@csrf<button class="btn btn-outline-secondary btn-sm">Send new download links</button></form>
  @endif
  <form method="POST" action="{{ route('app.orders.note', $order) }}" class="mb-3">@csrf<label class="form-label" for="note">Internal note</label><textarea class="form-control mb-2" id="note" name="note" maxlength="2000">{{ old('note', $order->note) }}</textarea><button class="btn btn-sm btn-outline-primary">Save note</button></form>
  @elseif ($order->note)<p>{{ $order->note }}</p>@endif
  <h2 class="h6">History</h2>
  @foreach ($events as $e)<div class="small">{{ $e->created_at }}: {{ $e->from_status === $e->to_status ? 'items edited' : str_replace('_', ' ', $e->to_status) }} by {{ $e->actor }}</div>@endforeach
</div></div>
@endsection
