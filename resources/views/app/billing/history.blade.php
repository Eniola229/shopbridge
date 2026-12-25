@if ($owner && $invoices->isNotEmpty())
<div class="card mt-3"><div class="card-body"><h2 class="h6">Billing history</h2>
  @foreach ($invoices as $i)<div class="d-flex gap-3 border-top py-2"><span>{{ \Illuminate\Support\Carbon::parse($i->paid_at)->format('j M Y') }}</span><span class="flex-grow-1">{{ $i->plan_name }} &middot; {{ $i->currency }} {{ number_format($i->amount_minor / 100, 2) }} @if ($i->refunded_at)(refunded)@endif</span><a href="{{ route('app.billing.invoice', $i->id) }}">PDF</a></div>@endforeach
</div></div>
@endif
