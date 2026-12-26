@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Subscription products')
@section('content')
@if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
@if (session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
<div class="card mb-3"><div class="card-body">
  <p>Customers subscribe on your store page. Each time an order is due, they are emailed a payment link. No card is stored or charged automatically. Needs online payments and public ordering to be on.</p>
  @forelse ($products as $p)
    <form method="POST" action="{{ route('app.recurring.product', $p) }}" class="d-flex flex-wrap gap-2 align-items-center mb-2">@csrf
      <span class="me-auto">{{ $p->name }}</span>
      <select class="form-select w-auto" name="every" aria-label="How often for {{ $p->name }}"><option value="">Not a subscription</option>
        @foreach (\App\Services\Commerce\Subscribers::EVERY as $v => $l)<option value="{{ $v }}" @selected($p->subscribe_every === $v)>{{ $l }}</option>@endforeach</select>
      <button class="btn btn-outline-primary btn-sm">Save</button>
    </form>
  @empty<p>No products yet.</p>@endforelse
  {{ $products->links() }}
</div></div>
<div class="card"><div class="card-body">
  <h2 class="h6">Subscribers</h2>
  <div class="table-responsive"><table class="table"><thead><tr><th>Customer</th><th>Product</th><th>How often</th><th>Next order</th><th>Status</th><th></th></tr></thead><tbody>
  @forelse ($subs as $s)<tr><td>{{ $s->customer }}</td><td>{{ $s->quantity }} x {{ $s->product }}</td><td>{{ \App\Services\Commerce\Subscribers::EVERY[$s->every] }}</td>
    <td>{{ $s->status === 'active' ? \Illuminate\Support\Carbon::parse($s->next_order_at)->format('j M Y') : '' }}</td><td>{{ ucfirst($s->status) }}@if ($s->problem)<div class="small text-danger">{{ $s->problem }}</div>@endif</td><td>
    @if ($s->status === 'active')<form method="POST" action="{{ route('app.recurring.cancel', $s->id) }}" onsubmit="return confirm('Cancel this subscription?')">@csrf<button class="btn btn-outline-danger btn-sm">Cancel</button></form>@endif</td></tr>
  @empty<tr><td colspan="6">No subscribers yet.</td></tr>@endforelse
  </tbody></table></div>{{ $subs->links() }}
</div></div>
@endsection
