@extends('layouts.auth')
@section('title', 'Join the admin team')
@section('lead', 'Hi '.$invitation->name.'. Choose a password. Next you will set up two-factor.')
@section('content')
<form method="POST" action="{{ route('admin.invite.accept', $token) }}" novalidate>@csrf
    <div class="mb-3"><label class="form-label">Email</label><input class="form-control form-control-lg" value="{{ $invitation->email }}" disabled></div>
    <x-field name="password" label="Password" type="password" autocomplete="new-password" hint="At least 10 characters, with upper and lower case letters and a number." required autofocus />
    <x-field name="password_confirmation" label="Repeat the password" type="password" autocomplete="new-password" required />
    <div class="d-grid"><button class="btn btn-lg btn-primary" type="submit">Create my account</button></div>
</form>
@endsection
