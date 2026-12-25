@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', $u->name)
@section('content')
<div class="d-flex gap-2 flex-wrap mb-3">
  @can('plans.edit')
    <form method="POST" action="{{ route('admin.customers.plan', $u) }}" class="d-flex gap-2 mb-2">@csrf<select class="form-select" name="plan_id" aria-label="Plan">@foreach (\App\Models\Plan::where('active', true)->orderBy('sort')->get() as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select><button class="btn btn-outline-primary">Give plan</button></form>
  @endcan
  @can('features.manage')
    <form method="POST" action="{{ route('admin.customers.features', $u) }}" class="row g-2 mb-2">@csrf
      <div class="col-6"><select class="form-select" name="feature_key" aria-label="Feature">@foreach (\Illuminate\Support\Facades\DB::table('features')->orderBy('sort')->get() as $f)<option value="{{ $f->key }}">{{ $f->name }}</option>@endforeach</select></div>
      <div class="col-3"><select class="form-select" name="mode" aria-label="Change"><option value="grant">Grant</option><option value="revoke">Block</option><option value="remove">Remove override</option></select></div>
      <div class="col-3"><input class="form-control" type="number" min="0" name="quota" placeholder="Limit" aria-label="Limit, empty for none"></div>
      <div class="col-6"><input class="form-control" name="reason" required placeholder="Reason" aria-label="Reason"></div>
      <div class="col-3"><input class="form-control" type="date" name="expires_at" aria-label="Expires"></div>
      <div class="col-3 d-grid"><button class="btn btn-outline-primary">Save</button></div>
    </form>
  @endcan
  @can('customers.suspend')
    @if ($u->isSuspended())
      <form method="POST" action="{{ route('admin.customers.reactivate', $u) }}">@csrf<button class="btn btn-outline-primary">Reactivate</button></form>
    @else
      <form method="POST" action="{{ route('admin.customers.suspend', $u) }}" class="d-flex gap-2">@csrf<input class="form-control" name="reason" placeholder="Reason for suspending" required maxlength="500"><button class="btn btn-outline-danger">Suspend</button></form>
    @endif
    @unless ($u->hasVerifiedEmail())<form method="POST" action="{{ route('admin.customers.resend', $u) }}">@csrf<button class="btn btn-outline-primary">Resend verification</button></form>@endunless
  @endcan
  @can('customers.impersonate')@unless ($u->isSuspended())<form method="POST" action="{{ route('admin.customers.impersonate', $u) }}">@csrf<button class="btn btn-outline-secondary">View as user</button></form>@endunless @endcan
</div>
<ul class="nav nav-tabs mb-3">
  @foreach (['profile' => 'Profile', 'subscription' => 'Subscription', 'businesses' => 'Businesses', 'activity' => 'Activity', 'notes' => 'Notes'] as $k => $label)
  <li class="nav-item"><a class="nav-link {{ $tab === $k ? 'active' : '' }}" href="{{ route('admin.customers.show', ['customer' => $u, 'tab' => $k]) }}">{{ $label }}</a></li>
  @endforeach
</ul>
<div class="card"><div class="card-body">
@if ($tab === 'profile')
  <dl class="row mb-0">
  @foreach (['Email' => $u->email, 'Country' => $u->country ?: 'Not set', 'Currency' => $u->display_currency, 'Time zone' => $u->timezone, 'Status' => ucfirst($u->status), 'Suspension reason' => $u->suspension_reason ?: 'None', 'Email verified' => $u->email_verified_at?->format('j M Y H:i') ?? 'No', 'Last login' => $u->last_login_at?->format('j M Y H:i') ?? 'Never', 'Joined' => $u->created_at->format('j M Y')] as $k => $v)
    <dt class="col-sm-3">{{ $k }}</dt><dd class="col-sm-9">{{ $v }}</dd>
  @endforeach
  </dl>
@elseif ($tab === 'subscription')
  @cannot('plans.edit')<p class="mb-0">You do not have access to billing details.</p>@else
  @forelse ($billing as $b)
    <h2 class="h6">{{ $b->name }}</h2>
    <dl class="row">
    @foreach (['Plan' => $b->plan?->name ?? 'No plan', 'Tier' => ! $b->plan ? 'No plan chosen' : ($b->plan->monthly_minor === 0 ? 'Free tier' : ($b->current ? 'Paid' : 'Paid plan, no live subscription (given by admin)')), 'Status' => $b->current ? ucfirst(str_replace('_', ' ', $b->current->status)) : 'No live subscription', 'Price' => $b->current ? '$'.number_format($b->current->amount_minor / 100, 2).' / '.$b->current->interval : 'None', 'Next payment' => $b->current?->nextPaymentAt()?->format('j M Y') ?? 'None', 'Trial ends' => $b->current?->trial_ends_at?->format('j M Y') ?? 'No trial', 'Cancels at period end' => $b->current?->cancel_at_period_end ? 'Yes' : 'No'] as $k => $v)
      <dt class="col-sm-3">{{ $k }}</dt><dd class="col-sm-9">{{ $v }}</dd>
    @endforeach
    </dl>
    @if ($b->subscriptions->isNotEmpty())<p>History: @foreach ($b->subscriptions as $s)<a class="me-3" href="{{ route('admin.subscriptions.show', $s->id) }}">{{ $s->plan?->name ?? 'Deleted plan' }} ({{ str_replace('_', ' ', $s->status) }}, {{ $s->created_at->format('j M Y') }})</a>@endforeach</p>@endif
    <h3 class="h6">Invoices</h3>
    @include('admin.subscriptions.invoices', ['invoices' => $b->invoices])
  @empty<p class="mb-0">This user owns no business, so has no subscription of their own.</p>@endforelse
  @endcannot
@elseif ($tab === 'businesses')
  @include('admin.customers.businesses')
@elseif ($tab === 'activity')
  @forelse ($logs as $l)<p class="mb-2">{{ $l->created_at }} &middot; {{ $l->action }} &middot; {{ $l->actor_label }}</p>@empty<p class="mb-0">No activity yet.</p>@endforelse
  {{ $logs->links() }}
@else
  <form method="POST" action="{{ route('admin.customers.note', $u) }}" class="mb-3">@csrf<textarea class="form-control mb-2" name="body" rows="3" maxlength="2000" required aria-label="Note"></textarea><button class="btn btn-primary">Add note</button></form>
  @foreach ($notes as $n)<p style="white-space:pre-line">{{ $n->body }}<br><small class="text-muted">{{ $n->admin_name }}, {{ $n->created_at }}</small></p>@endforeach
@endif
</div></div>
@endsection
