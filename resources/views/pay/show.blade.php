<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Pay {{ $business->name }}</title>
<style>body{font-family:system-ui;max-width:440px;margin:0 auto;padding:24px}input,select,button{font:inherit;width:100%;box-sizing:border-box;padding:10px;margin-bottom:10px}td{padding:4px 0}table{width:100%}td+td{text-align:right}</style></head>
<body><h1>{{ $business->name }}</h1><p>Order {{ $order->reference }}</p>
@if (session('error'))<p role="alert">{{ session('error') }}</p>@endif
<table>@foreach ($items as $i)<tr><td>{{ $i->quantity }} x {{ $i->name }}</td><td>{{ number_format($i->price_minor * $i->quantity / 100, 2) }}</td></tr>@endforeach
@if ($order->discount_minor)<tr><td>Discount</td><td>-{{ number_format($order->discount_minor / 100, 2) }}</td></tr>@endif
@if ($order->delivery_zone)<tr><td>Delivery ({{ $order->delivery_zone }})</td><td>{{ number_format($order->shipping_minor / 100, 2) }}</td></tr>@endif
@if ($order->tax_minor)<tr><td>{{ $order->tax_inclusive ? 'Includes tax' : 'Tax' }}</td><td>{{ number_format($order->tax_minor / 100, 2) }}</td></tr>@endif
<tr><td><strong>Total</strong></td><td><strong>{{ $order->currency }} {{ number_format($order->total_minor / 100, 2) }}</strong></td></tr></table>
@if ($paid)<p>This order is already paid. Thank you.</p>
@elseif ($order->status === 'cancelled' || $connections->isEmpty())<p>Online payment is not available for this order. Please contact the seller.</p>
@else
<form method="POST" action="{{ route('pay.start', $token) }}">@csrf
  <label for="email">Email for your receipt</label><input id="email" type="email" name="email" required value="{{ old('email', $order->customer?->email) }}">
  <label for="c">Pay with</label><select id="c" name="connection">@foreach ($connections as $c)<option value="{{ $c->id }}">{{ \App\Services\Payments\PaymentService::NAMES[$c->provider] }}</option>@endforeach</select>
  <button>Pay now</button>
</form>
@endif
</body></html>
