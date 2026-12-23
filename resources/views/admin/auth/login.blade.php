@extends('layouts.auth')
@section('title', 'Admin log in')
@section('content')
<form method="POST" action="{{ route('admin.login') }}" novalidate>@csrf
    <x-field name="email" label="Email" type="email" autocomplete="username" required autofocus />
    <x-field name="password" label="Password" type="password" autocomplete="current-password" required />
    <div class="d-grid"><button class="btn btn-lg btn-primary" type="submit">Continue</button></div>
</form>
@endsection
@section('below')<div class="text-center mb-3"><a href="{{ route('admin.password.request') }}">Forgot password?</a></div>@endsection
