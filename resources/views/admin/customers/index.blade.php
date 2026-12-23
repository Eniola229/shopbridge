@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Users')
@section('content')
<div class="card"><div class="card-body">
  <form method="GET" class="d-flex gap-2 mb-3"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Name or email" aria-label="Search"><button class="btn btn-primary" type="submit">Search</button></form>
  <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Name</th><th>Joined</th><th>Last login</th><th>Status</th><th></th></tr></thead><tbody>
  @forelse ($users as $u)
    <tr><td><a href="{{ route('admin.customers.show', $u) }}">{{ $u->name }}</a><div class="small text-body-secondary">{{ $u->email }}</div></td><td>{{ $u->created_at->format('j M Y') }}</td><td>{{ $u->last_login_at?->diffForHumans() ?? 'never' }}</td>
      <td><span class="badge {{ $u->isSuspended() ? 'bg-danger' : 'bg-success' }}">{{ $u->status }}</span></td>
      <td class="text-end">@can('customers.suspend')
        @if ($u->isSuspended())
          <form method="POST" action="{{ route('admin.customers.reactivate', $u) }}">@csrf<button class="btn btn-sm btn-outline-primary" type="submit">Reactivate</button></form>
        @else
          <form method="POST" action="{{ route('admin.customers.suspend', $u) }}" onsubmit="var r=prompt('Why are you suspending this user?');if(!r){return false}this.reason.value=r;return true">@csrf<input type="hidden" name="reason"><button class="btn btn-sm btn-outline-danger" type="submit">Suspend</button></form>
        @endif
      @endcan</td></tr>
  @empty<tr><td colspan="5"><x-empty title="No users found" text="Try another search." /></td></tr>
  @endforelse
  </tbody></table></div>
  {{ $users->links() }}
</div></div>
@endsection
