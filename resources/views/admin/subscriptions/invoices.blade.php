@if ($invoices->isEmpty())<p class="mb-0">No invoices yet.</p>@else
<div class="table-responsive"><table class="table mb-0">
  <thead><tr><th>Number</th><th>Plan</th><th>Amount</th><th>Paid</th><th>Refunded</th></tr></thead>
  <tbody>@foreach ($invoices as $i)<tr><td>{{ $i->number }}</td><td>{{ $i->plan_name }}</td><td>{{ $i->currency }} {{ number_format($i->amount_minor / 100, 2) }}</td><td>{{ \Illuminate\Support\Carbon::parse($i->paid_at)->format('j M Y') }}</td><td>{{ $i->refunded_at ? \Illuminate\Support\Carbon::parse($i->refunded_at)->format('j M Y') : 'No' }}</td></tr>@endforeach</tbody>
</table></div>
@endif
