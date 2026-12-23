@extends('layouts.site-auth')
@section('title', 'Log in')
@section('flow', 'login')
@section('hello', 'Welcome back! Good to see you again.')
@section('content')
<form method="POST" action="{{ route('login') }}" novalidate>@csrf
    <x-sfield name="email" label="Email" type="email" autocomplete="email" required autofocus />
    <x-sfield name="password" label="Password" type="password" autocomplete="current-password" required />
    <div style="display:flex;justify-content:space-between;margin-bottom:18px;gap:10px;flex-wrap:wrap">
        <label class="pz-check" style="margin:0"><input type="checkbox" name="remember" value="1"> Keep me logged in</label>
        <a href="{{ route('password.request') }}">Forgot password?</a></div>
    <button class="pz-btn pz-btn-primary pz-btn-lg pz-btn-block" type="submit">Log in <x-icon name="arrow-right" /></button>
    @if (config('services.google.client_id'))<div class="pz-or">or</div><a class="pz-btn pz-btn-ghost pz-btn-lg pz-btn-block" href="{{ route('google.redirect') }}">Continue with Google</a><p style="font-size:.85rem;color:var(--pz-muted);margin-top:8px">A new account made with Google accepts our <a href="{{ route('legal', 'terms-of-service') }}">Terms</a>, <a href="{{ route('legal', 'privacy-policy') }}">Privacy Policy</a> and <a href="{{ route('legal', 'acceptable-use-policy') }}">Acceptable Use Policy</a>.</p>@endif
</form>
@endsection
@section('below')<p style="margin-top:24px">New here? <a href="{{ route('register') }}">Create an account</a></p>@endsection
