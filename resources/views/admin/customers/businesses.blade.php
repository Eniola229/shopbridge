{{-- Totals for the businesses this person owns, then the counts for each business. --}}
@php
  $owned = $businesses->where('role', 'owner');
  $money = fn ($totals) => $totals->isEmpty() ? '0' : $totals->map(fn ($minor, $currency) => $currency.' '.number_format($minor / 100, 2))->join(', ');
  $sum = fn (string $key) => $owned->sum(fn ($b) => $b->counts[$key]);
  $allValue = $owned->flatMap(fn ($b) => $b->order_value->map(fn ($v, $c) => [$c, $v])->values())->groupBy(0)->map(fn ($g) => $g->sum(1));
@endphp
@if ($businesses->isEmpty())
  <p class="mb-0">No business yet.</p>
@else
  <h2 class="h6">All businesses this user owns</h2>
  <div class="row g-2 mb-4">
    @foreach (['Businesses' => number_format($owned->count()), 'Products' => number_format($sum('Products')), 'Orders' => number_format($sum('Orders')), 'Bookings' => number_format($sum('Bookings')), 'Total order value' => $money($allValue)] as $label => $value)
      <div class="{{ $loop->last ? 'col-12 col-md-4' : 'col-6 col-md-2' }}"><div class="border rounded p-3 h-100"><div class="small text-body-secondary">{{ $label }}</div><div class="fs-4 fw-semibold">{{ $value }}</div></div></div>
    @endforeach
  </div>
  <p class="small text-body-secondary">Click a business to see its counts.</p>
  @foreach ($businesses as $b)
    <details class="border rounded mb-2" @if ($businesses->count() === 1) open @endif>
      <summary class="p-3"><strong>{{ $b->name }}</strong> <span class="badge text-bg-secondary">{{ ucfirst(str_replace('_', ' ', $b->role)) }}</span>
        <span class="text-body-secondary small ms-2">{{ $b->plan }} &middot; {{ number_format($b->counts['Products']) }} products &middot; {{ number_format($b->orders) }} orders &middot; {{ $money($b->order_value) }}</span></summary>
      <div class="p-3 border-top">
        <div class="row g-2 mb-3">
          <div class="col-12 col-md-6"><div class="border rounded p-3 h-100"><div class="small text-body-secondary">Total order value (without cancelled and refunded)</div><div class="fs-4 fw-semibold">{{ $money($b->order_value) }}</div></div></div>
          <div class="col-12 col-md-6"><div class="border rounded p-3 h-100"><div class="small text-body-secondary">Of which paid</div><div class="fs-4 fw-semibold">{{ $money($b->paid_value) }}</div></div></div>
          @foreach ($b->counts as $label => $n)
            <div class="col-6 col-md-3"><div class="border rounded p-3 h-100"><div class="small text-body-secondary">{{ $label }}</div><div class="fs-4 fw-semibold">{{ number_format($n) }}</div></div></div>
          @endforeach
          <div class="col-6 col-md-3"><div class="border rounded p-3 h-100"><div class="small text-body-secondary">Storage used</div><div class="fs-4 fw-semibold">{{ $b->storage >= 1073741824 ? number_format($b->storage / 1073741824, 2).' GB' : number_format($b->storage / 1048576, 1).' MB' }}</div></div></div>
        </div>
        <p class="small mb-1">Connected channels: {{ $b->channels ?: 'none' }}. Zernio cost this billing period: {{ $b->zernio_spend === null ? 'not available' : 'USD '.number_format($b->zernio_spend, 2) }}</p>
        @if ($b->order_statuses->isNotEmpty())<p class="small mb-0">Orders by status: {{ $b->order_statuses->map(fn ($n, $status) => ucfirst(str_replace('_', ' ', $status)).' '.$n)->join(', ') }}</p>@endif
      </div>
    </details>
  @endforeach
@endif
