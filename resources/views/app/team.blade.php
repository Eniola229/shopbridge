@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Team')
@section('content')
@php use App\Models\BusinessMember; @endphp
@if ($canManage)
<div class="card"><div class="card-header"><h2 class="h5 mb-0">Invite someone to {{ $business->name }}</h2></div><div class="card-body">
  <form class="row g-2" method="POST" action="{{ route('app.team.invite') }}" novalidate>@csrf
    <div class="col-md-6"><input class="form-control @error('email') is-invalid @enderror" type="email" name="email" value="{{ old('email') }}" placeholder="Their email" aria-label="Email" required>@error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-4"><select class="form-select" name="role" aria-label="Role">@foreach (BusinessMember::ASSIGNABLE as $r)<option value="{{ $r }}" @selected(old('role') === $r)>{{ BusinessMember::ROLES[$r] }}</option>@endforeach</select></div>
    <div class="col-md-2 d-grid"><button class="btn btn-primary" type="submit">Invite</button></div>
  </form>
  <p class="small text-body-secondary mt-2 mb-0">Managers add and change products. Sales agents and Viewers can look but not change them.</p>
</div></div>
@endif

<div class="card"><div class="card-header"><h2 class="h5 mb-0">People</h2></div><div class="card-body">
  <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Name</th><th>Role</th><th></th></tr></thead><tbody>
  @foreach ($members as $m)
    <tr><td>{{ $m->user->name }}<div class="small text-body-secondary">{{ $m->user->email }}</div></td>
      <td>
        @if ($canManage && $m->role !== 'owner')
          <form class="d-flex gap-2" method="POST" action="{{ route('app.team.update', $m) }}">@csrf @method('PUT')
            <select class="form-select form-select-sm w-auto" name="role" aria-label="Role of {{ $m->user->name }}">@foreach (BusinessMember::ASSIGNABLE as $r)<option value="{{ $r }}" @selected($m->role === $r)>{{ BusinessMember::ROLES[$r] }}</option>@endforeach</select>
            <button class="btn btn-sm btn-outline-secondary" type="submit">Save</button></form>
        @else{{ BusinessMember::ROLES[$m->role] ?? $m->role }}@endif
      </td>
      <td class="text-end">
        @if ($m->role !== 'owner' && ($canManage || $m->user_id === auth('web')->id()))
          <form method="POST" action="{{ route('app.team.destroy', $m) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from($m->user_id === auth('web')->id() ? 'Leave this team?' : 'Remove '.$m->user->name.' from the team?') }})">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">{{ $m->user_id === auth('web')->id() ? 'Leave' : 'Remove' }}</button></form>
        @endif
      </td></tr>
  @endforeach
  </tbody></table></div>
</div></div>

@if ($canManage && $invitations->isNotEmpty())
<div class="card"><div class="card-header"><h2 class="h5 mb-0">Waiting to join</h2></div><div class="card-body">
  <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Email</th><th>Role</th><th>Status</th><th></th></tr></thead><tbody>
  @foreach ($invitations as $i)
    <tr><td>{{ $i->email }}</td><td>{{ BusinessMember::ROLES[$i->role] }}</td><td>{{ $i->status() === 'expired' ? 'Expired' : 'Sent, expires '.$i->expires_at->format('j M H:i').' UTC' }}</td>
      <td class="text-end text-nowrap">
        <form class="d-inline" method="POST" action="{{ route('app.team.resend', $i) }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Resend</button></form>
        <form class="d-inline" method="POST" action="{{ route('app.team.revoke', $i) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Cancel</button></form>
      </td></tr>
  @endforeach
  </tbody></table></div>
</div></div>
@endif
@endsection
