@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Subscriptions')
@section('content')
<div class="row g-2 mb-3">
  @foreach (['active', 'trialing', 'past_due', 'canceled'] as $s)
  <div class="col-6 col-md-3"><div class="card"><div class="card-body"><div class="small text-body-secondary">{{ ucfirst(str_replace('_', ' ', $s)) }}</div><div class="fs-4">{{ $counts[$s] ?? 0 }}</div></div></div></div>
  @endforeach
</div>
<form class="row g-2 mb-3">
  <div class="col-md-5"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Name, email or business" aria-label="Search"></div>
  <div class="col-md-3"><select class="form-select" name="status" aria-label="Status"><option value="">All statuses</option>@foreach ($statuses as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst(str_replace('_', ' ', $s)) }}</option>@endforeach</select></div>
  <div class="col-md-3"><select class="form-select" name="plan" aria-label="Plan"><option value="">All plans</option>@foreach ($plans as $p)<option value="{{ $p->id }}" @selected(request('plan') === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
  <div class="col-md-1 d-grid"><button class="btn btn-primary">Filter</button></div>
</form>
<div class="card"><div class="table-responsive"><table class="table mb-0 align-middle">
  <thead><tr><th>Customer</th><th>Business</th><th>Plan</th><th>Price</th><th>Status</th><th>Next payment</th><th></th></tr></thead>
  <tbody>
  @forelse ($subscriptions as $s)
    <tr><td>@if ($s->user_email)<a href="{{ route('admin.customers.show', ['customer' => $s->user_id, 'tab' => 'subscription']) }}">{{ $s->user_name }}</a><div class="small text-body-secondary">{{ $s->user_email }}</div>@else Deleted user @endif</td>
      <td>{{ $s->business_name }}</td><td>{{ $s->plan?->name ?? 'Deleted plan' }}</td><td>${{ number_format($s->amount_minor / 100, 2) }} / {{ $s->interval }}</td>
      <td>{{ ucfirst(str_replace('_', ' ', $s->status)) }}@if ($s->cancel_at_period_end)<div class="small">Cancels at period end</div>@endif</td>
      <td>{{ $s->nextPaymentAt()?->format('j M Y') ?? 'None' }}</td><td><a href="{{ route('admin.subscriptions.show', $s->id) }}">Details</a></td></tr>
  @empty
    <tr><td colspan="7">No subscriptions found.</td></tr>
  @endforelse
  </tbody>
</table></div></div>
<div class="mt-3">{{ $subscriptions->links() }}</div>
@endsection
