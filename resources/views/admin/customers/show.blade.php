@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', $u->name)
@section('content')
<div class="d-flex gap-2 flex-wrap mb-3">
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
  @foreach (['profile' => 'Profile', 'businesses' => 'Businesses', 'activity' => 'Activity', 'notes' => 'Notes'] as $k => $label)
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
@elseif ($tab === 'businesses')
  @forelse ($businesses as $b)<p><strong>{{ $b->name }}</strong> ({{ $b->currency }}), {{ str_replace('_', ' ', $b->role) }}</p>@empty<p class="mb-0">No business yet.</p>@endforelse
@elseif ($tab === 'activity')
  @forelse ($logs as $l)<p class="mb-2">{{ $l->created_at }} &middot; {{ $l->action }} &middot; {{ $l->actor_label }}</p>@empty<p class="mb-0">No activity yet.</p>@endforelse
  {{ $logs->links() }}
@else
  <form method="POST" action="{{ route('admin.customers.note', $u) }}" class="mb-3">@csrf<textarea class="form-control mb-2" name="body" rows="3" maxlength="2000" required aria-label="Note"></textarea><button class="btn btn-primary">Add note</button></form>
  @foreach ($notes as $n)<p style="white-space:pre-line">{{ $n->body }}<br><small class="text-muted">{{ $n->admin_name }}, {{ $n->created_at }}</small></p>@endforeach
@endif
</div></div>
@endsection
