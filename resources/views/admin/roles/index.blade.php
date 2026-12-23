@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Roles and permissions')
@section('content')
<div class="card"><div class="card-body">
<form method="POST" action="{{ route('admin.roles.update') }}">@csrf @method('PUT')
  <div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr><th style="min-width:260px">Permission</th>@foreach ($roles as $r)<th class="text-center">{{ $r->name }}<div class="small fw-normal text-body-secondary">{{ $r->admins_count }} admin(s)</div></th>@endforeach</tr></thead>
    <tbody>
    @foreach ($groups as $group => $items)
      <tr class="table-active"><th colspan="{{ $roles->count() + 1 }}">{{ $group }}</th></tr>
      @foreach ($items as $key => $label)
        <tr><td>{{ $label }}<div class="small text-body-secondary"><code>{{ $key }}</code></div></td>
        @foreach ($roles as $r)
          <td class="text-center">
            @if ($r->isSuper())<input class="form-check-input" type="checkbox" checked disabled aria-label="{{ $r->name }} has {{ $label }}">
            @else<input class="form-check-input" type="checkbox" name="permissions[{{ $r->id }}][]" value="{{ $key }}" @checked($r->permissions->contains('key', $key)) aria-label="{{ $r->name }} can {{ $label }}">@endif
          </td>
        @endforeach</tr>
      @endforeach
    @endforeach
    </tbody></table></div>
  <button class="btn btn-primary" type="submit">Save permissions</button>
  <span class="text-body-secondary ms-2">Super Admin always has every permission.</span>
</form></div></div>

<div class="row">
  <div class="col-lg-6"><div class="card"><div class="card-header"><h2 class="h5 mb-0">New role</h2></div><div class="card-body">
    <form method="POST" action="{{ route('admin.roles.store') }}" novalidate>@csrf
      <x-field name="name" label="Role name" required />
      <x-field name="description" label="What is it for? (optional)" />
      <button class="btn btn-primary" type="submit">Create role</button>
    </form></div></div></div>
  <div class="col-lg-6"><div class="card"><div class="card-header"><h2 class="h5 mb-0">Delete a role</h2></div><div class="card-body">
    @php $deletable = $roles->where('is_protected', false)->where('admins_count', 0); @endphp
    @forelse ($deletable as $r)
      <form class="d-flex justify-content-between align-items-center mb-2" method="POST" action="{{ route('admin.roles.destroy', $r) }}" onsubmit="return confirm('Delete the role {{ e($r->name) }}?')">@csrf @method('DELETE')
        <span>{{ $r->name }}</span><button class="btn btn-sm btn-outline-danger" type="submit">Delete</button></form>
    @empty<p class="text-body-secondary mb-0">Only roles with no admins and that are not protected can be deleted.</p>@endforelse
  </div></div></div>
</div>
@endsection
