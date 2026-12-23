@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Admin team')
@section('content')
<div class="card"><div class="card-header d-flex justify-content-between align-items-center"><h2 class="h5 mb-0">Admins</h2>
  @can('admins.invite')<a class="btn btn-primary" href="{{ route('admin.team.create') }}"><x-icon name="user-plus" /> Invite an admin</a>@endcan</div>
<div class="card-body"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Name</th><th>Role</th><th>2FA</th><th>Status</th><th>Last login</th><th></th></tr></thead><tbody>
@foreach ($admins as $a)
  <tr><td>{{ $a->name }}<div class="small text-body-secondary">{{ $a->email }}</div></td><td>{{ $a->role?->name }}</td>
    <td>{{ $a->hasTwoFactor() ? 'On' : 'Not set up' }}</td>
    <td><span class="badge {{ $a->isSuspended() ? 'bg-danger-subtle text-danger-emphasis' : 'bg-success-subtle text-success-emphasis' }}">{{ $a->status }}</span>@if($a->isLocked()) <span class="badge bg-warning-subtle text-warning-emphasis">locked</span>@endif</td>
    <td>{{ $a->last_login_at?->diffForHumans() ?? 'never' }}<div class="small text-body-secondary">{{ $a->last_login_ip }}</div></td>
    <td class="text-end text-nowrap">
      @can('audit.view')<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.audit.index', ['q' => $a->email]) }}">Activity</a>@endcan
      @can('roles.manage')<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.team.edit', $a) }}">Role</a>@endcan
      @can('admins.suspend')
        <form class="d-inline" method="POST" action="{{ route('admin.team.logout', $a) }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Sign out</button></form>
        <form class="d-inline" method="POST" action="{{ route('admin.team.reset2fa', $a) }}" onsubmit="return confirm('Reset two-factor for {{ e($a->name) }}? They must set it up again.')">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Reset 2FA</button></form>
        @if ($a->isSuspended())
          <form class="d-inline" method="POST" action="{{ route('admin.team.reactivate', $a) }}">@csrf<button class="btn btn-sm btn-outline-primary" type="submit">Reactivate</button></form>
        @elseif (! $a->is(auth('admin')->user()))
          <form class="d-inline" method="POST" action="{{ route('admin.team.suspend', $a) }}" onsubmit="var r=prompt('Why are you suspending {{ e($a->name) }}?');if(!r){return false}this.reason.value=r;return true">@csrf<input type="hidden" name="reason"><button class="btn btn-sm btn-outline-danger" type="submit">Suspend</button></form>
        @endif
      @endcan
    </td></tr>
@endforeach
</tbody></table></div></div></div>

<div class="card"><div class="card-header"><h2 class="h5 mb-0">Invitations</h2></div><div class="card-body">
@forelse ($invitations as $i)
  @if ($loop->first)<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Expires</th><th></th></tr></thead><tbody>@endif
  <tr><td>{{ $i->name }}<div class="small text-body-secondary">{{ $i->email }}</div></td><td>{{ $i->role->name }}</td><td>{{ $i->status() }}</td><td>{{ $i->expires_at->format('j M Y H:i') }}</td>
    <td class="text-end text-nowrap">@can('admins.invite')
      @if ($i->status() !== 'revoked')
      <form class="d-inline" method="POST" action="{{ route('admin.team.resend', $i) }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Resend</button></form>
      <form class="d-inline" method="POST" action="{{ route('admin.team.revoke', $i) }}" onsubmit="return confirm('Cancel this invitation? The link will stop working.')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Cancel</button></form>
      @endif @endcan</td></tr>
  @if ($loop->last)</tbody></table></div>@endif
@empty<x-empty title="No pending invitations" text="Invite someone to give them access to the admin panel." />@endforelse
</div></div>
@endsection
