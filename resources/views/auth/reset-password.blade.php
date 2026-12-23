@extends('layouts.site-auth')
@section('title', 'Choose a new password')
@section('flow', 'reset')
@section('step', '3')
@section('hello', 'Almost done. Pick something strong.')
@section('content')
<form method="POST" action="{{ route('password.update') }}" novalidate>@csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <x-sfield name="email" label="Email" type="email" :value="$email" autocomplete="email" required />
    <x-sfield name="password" label="New password" type="password" autocomplete="new-password" hint="At least 10 characters, with upper and lower case letters and a number." required />
    <x-sfield name="password_confirmation" label="Repeat the new password" type="password" autocomplete="new-password" required />
    <button class="pz-btn pz-btn-primary pz-btn-lg pz-btn-block" type="submit">Change password</button>
</form>
@endsection
