@extends('layouts.site-auth')
@section('title', 'Reset your password')
@section('flow', 'reset')
@section('step', '1')
@section('hello', 'No stress. It happens to everyone.')
@section('lead', 'Enter your email and we will send you a link.')
@section('content')
<form method="POST" action="{{ route('password.email') }}" novalidate>@csrf
    <x-sfield name="email" label="Email" type="email" autocomplete="email" required autofocus />
    <button class="pz-btn pz-btn-primary pz-btn-lg pz-btn-block" type="submit">Send reset link</button>
</form>
@endsection
@section('below')<p style="margin-top:24px"><a href="{{ route('login') }}">Back to log in</a></p>@endsection
