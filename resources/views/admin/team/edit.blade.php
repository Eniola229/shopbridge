@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Change role: '.$admin->name)
@section('content')
<div class="card" style="max-width:640px"><div class="card-body">
<form method="POST" action="{{ route('admin.team.update', $admin) }}" novalidate>@csrf @method('PUT')
  <div class="mb-3"><label class="form-label" for="role_id">Role</label>
    <select class="form-select form-select-lg" id="role_id" name="role_id">@foreach ($roles as $r)<option value="{{ $r->id }}" @selected($admin->role_id === $r->id)>{{ $r->name }}</option>@endforeach</select></div>
  <button class="btn btn-primary" type="submit">Save role</button> <a class="btn btn-outline-secondary" href="{{ route('admin.team.index') }}">Cancel</a>
</form></div></div>
@endsection
