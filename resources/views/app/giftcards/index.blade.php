@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Gift cards')
@section('content')
@if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
@if (session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card mb-3"><div class="card-body">
  <h2 class="h6">Sell gift cards on your store page</h2>
  <p>Customers buy a card and pay online. It is emailed only after the payment is confirmed. Needs online payments and public ordering to be on.</p>
  <form method="POST" action="{{ route('app.giftcards.sales') }}">@csrf
    <button class="btn btn-outline-primary" name="gift_card_sales" value="{{ $shop->gift_card_sales ? 0 : 1 }}">Turn online sales {{ $shop->gift_card_sales ? 'off' : 'on' }}</button>
  </form>
</div></div>
<div class="card"><div class="card-body">
  <p>Or make a card yourself after taking payment. A card can cover part of an order; the customer pays the rest online.</p>
  <form method="POST" action="{{ route('app.giftcards.store') }}" class="row g-2 mb-3">@csrf
    <div class="col-md-2"><input class="form-control" type="number" step="0.01" min="1" name="amount" placeholder="Amount" aria-label="Amount" required></div>
    <div class="col-md-3"><input class="form-control" type="email" name="recipient_email" placeholder="Email it to (optional)" aria-label="Recipient email"></div>
    <div class="col-md-3"><input class="form-control" name="recipient_name" placeholder="Their name (optional)" aria-label="Recipient name"></div>
    <div class="col-md-3"><input class="form-control" type="date" name="expires_at" aria-label="Expiry date (optional)" title="Expiry date (optional)"></div>
    <div class="col-md-10"><input class="form-control" name="message" maxlength="500" placeholder="Message (optional)" aria-label="Message"></div>
    <div class="col-md-2"><button class="btn btn-primary">Create</button></div>
  </form>
  <div class="table-responsive"><table class="table"><thead><tr><th>Code</th><th>Value</th><th>Balance</th><th>For</th><th>Expires</th><th></th></tr></thead><tbody>
  @forelse ($cards as $c)<tr><td><code>{{ $c->pending ? 'Waiting for payment' : $c->code }}</code></td><td>{{ $c->currency }} {{ number_format($c->initial_minor / 100, 2) }}</td><td>{{ number_format($c->balance_minor / 100, 2) }}</td><td>{{ $c->recipient_email }}</td><td>{{ $c->expires_at ? \Illuminate\Support\Carbon::parse($c->expires_at)->format('j M Y') : 'Never' }}</td><td>
    @unless ($c->pending)<form method="POST" action="{{ route('app.giftcards.toggle', $c->id) }}">@csrf<button class="btn btn-outline-secondary btn-sm">{{ $c->active ? 'Disable' : 'Enable' }}</button></form>@endunless</td></tr>
  @empty<tr><td colspan="6">No gift cards yet.</td></tr>@endforelse
  </tbody></table></div>{{ $cards->links() }}
</div></div>
@endsection
