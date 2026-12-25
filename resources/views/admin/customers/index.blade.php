@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Users')
@section('content')
<div class="card"><div class="card-body">
  <form method="GET" class="row g-2 mb-3">
    <div class="col-md-3"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Name or email" aria-label="Search"></div>
    @foreach (['status' => ['Any status', ['active' => 'Active', 'suspended' => 'Suspended']], 'verified' => ['Verified or not', ['yes' => 'Verified', 'no' => 'Not verified']], 'plan' => ['Any plan', ['free' => 'Free tier', 'paid' => 'Paid plans', 'none' => 'No plan'] + $plans->pluck('name', 'id')->all()], 'subscription' => ['Any subscription', ['trialing' => 'Trialing', 'active' => 'Active', 'past_due' => 'Past due', 'unpaid' => 'Unpaid', 'canceled' => 'Canceled']], 'country' => ['All countries', $countries->combine($countries)->all()]] as $name => [$any, $options])
      <div class="col-6 col-md-3"><select class="form-select" name="{{ $name }}" aria-label="{{ $any }}"><option value="">{{ $any }}</option>@foreach ($options as $value => $label)<option value="{{ $value }}" @selected(request($name) === (string) $value)>{{ $label }}</option>@endforeach</select></div>
    @endforeach
    <div class="col-6 col-md-3"><input class="form-control" type="date" name="from" value="{{ request('from') }}" aria-label="Joined from" title="Joined from"></div>
    <div class="col-6 col-md-3"><input class="form-control" type="date" name="to" value="{{ request('to') }}" aria-label="Joined to" title="Joined to"></div>
    <div class="col-12 d-flex gap-2"><button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-outline-secondary" href="{{ route('admin.customers.index') }}">Clear</a></div>
  </form>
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
  @empty<tr><td colspan="5"><x-empty title="No users found" text="Try other filters." /></td></tr>
  @endforelse
  </tbody></table></div>
  {{ $users->links() }}
</div></div>
@endsection
