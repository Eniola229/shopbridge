@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Invite an admin')
@section('content')
<div class="card" style="max-width:640px"><div class="card-body">
<form method="POST" action="{{ route('admin.team.store') }}" novalidate>@csrf
  <x-field name="name" label="Name" required autofocus />
  <x-field name="email" label="Email" type="email" required />
  <div class="mb-3"><label class="form-label" for="role_id">Role</label>
    <select class="form-select form-select-lg @error('role_id') is-invalid @enderror" id="role_id" name="role_id">@foreach ($roles as $r)<option value="{{ $r->id }}" @selected(old('role_id') === $r->id)>{{ $r->name }}</option>@endforeach</select>
    @error('role_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
  <p class="text-body-secondary">They get an email with a link that works once and expires in {{ config('shopbridge.admin.invite_hours') }} hours.</p>
  <button class="btn btn-primary" type="submit">Send invitation</button>
</form></div></div>
@endsection
