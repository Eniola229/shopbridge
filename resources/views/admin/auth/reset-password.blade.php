@extends('layouts.auth')
@section('title', 'Choose a new password')
@section('content')
<form method="POST" action="{{ route('admin.password.update') }}" novalidate>@csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <x-field name="email" label="Email" type="email" :value="$email" required />
    <x-field name="password" label="New password" type="password" autocomplete="new-password" required />
    <x-field name="password_confirmation" label="Repeat the new password" type="password" autocomplete="new-password" required />
    <div class="d-grid"><button class="btn btn-lg btn-primary" type="submit">Change password</button></div>
</form>
@endsection
