@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Downloads: '.$customer->name)
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
<p><a href="{{ route('app.customers.show', $customer) }}">Back to {{ $customer->name }}</a></p>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Product</th><th>Order</th><th>Date</th><th>Used</th><th>Left</th><th>Link expires</th><th></th></tr></thead><tbody>
@forelse ($downloads as $d)
@php $open = ! $d->revoked_at && in_array($d->order_status, \App\Services\DigitalDelivery::PAID, true); @endphp
<tr>
  <td>{{ $d->product_name }}<div class="small text-body-secondary">{{ $d->file_name }}</div></td>
  <td><a href="{{ route('app.orders.show', $d->order_key) }}">{{ $d->reference }}</a></td>
  <td>{{ $d->created_at->format('j M Y') }}</td>
  <td>{{ $d->count }}</td>
  <td>{{ max(0, $d->max_downloads - $d->count) }}</td>
  <td>@if ($d->revoked_at) Replaced or cancelled @elseif ($d->expires_at?->isPast()) Expired {{ $d->expires_at->format('j M Y') }} @else {{ $d->expires_at?->format('j M Y H:i') ?? 'Never' }} @endif</td>
  <td class="text-end">
  @if ($open && auth('web')->user()->canManageProducts())
    <div class="d-flex gap-2 justify-content-end">
    @if ($d->usable())<form method="POST" action="{{ route('app.downloads.resend', $d->id) }}">@csrf<button class="btn btn-sm btn-outline-primary">Resend</button></form>@endif
    <form method="POST" action="{{ route('app.downloads.reset', $d->id) }}">@csrf<button class="btn btn-sm btn-outline-secondary">Reset</button></form>
    </div>
  @endif
  </td>
</tr>
@empty<tr><td colspan="7">This customer has no digital downloads yet. They appear after a digital order is marked paid.</td></tr>@endforelse
</tbody></table></div>{{ $downloads->links() }}
</div></div>
@endsection
