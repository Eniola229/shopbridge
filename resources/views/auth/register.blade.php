@extends('layouts.site-auth')
@section('title', 'Create your account')
@section('flow', 'signup')
@section('step', '1')
@section('hello', 'Hi! I am Pip. Let us set up your shop.')
@section('content')
<form method="POST" action="{{ route('register') }}" novalidate>@csrf
    <x-sfield name="name" label="Your name" autocomplete="name" required autofocus />
    <x-sfield name="email" label="Email" type="email" autocomplete="email" required />
    <x-sfield name="password" label="Password" type="password" autocomplete="new-password" hint="At least 10 characters, with upper and lower case letters and a number." required />
    <x-sfield name="password_confirmation" label="Repeat the password" type="password" autocomplete="new-password" required />
    <label class="pz-check"><input type="checkbox" name="terms" value="1" @checked(old('terms'))><span>I accept the <a href="{{ route('legal', 'terms-of-service') }}" target="_blank" rel="noopener">Terms of Service</a>, the <a href="{{ route('legal', 'privacy-policy') }}" target="_blank" rel="noopener">Privacy Policy</a> and the <a href="{{ route('legal', 'acceptable-use-policy') }}" target="_blank" rel="noopener">Acceptable Use Policy</a>.</span></label>
    @error('terms')<div class="pz-err" style="margin-top:-10px;margin-bottom:12px">{{ $message }}</div>@enderror
    <button class="pz-btn pz-btn-primary pz-btn-lg pz-btn-block" type="submit">Create my account <x-icon name="arrow-right" /></button>
    @if (config('services.google.client_id'))<div class="pz-or">or</div><a class="pz-btn pz-btn-ghost pz-btn-lg pz-btn-block" href="{{ route('google.redirect') }}">Continue with Google</a><p style="font-size:.85rem;color:var(--pz-muted);margin-top:8px">A new account made with Google accepts our <a href="{{ route('legal', 'terms-of-service') }}">Terms</a>, <a href="{{ route('legal', 'privacy-policy') }}">Privacy Policy</a> and <a href="{{ route('legal', 'acceptable-use-policy') }}">Acceptable Use Policy</a>.</p>@endif
</form>
@endsection
@section('below')<p style="margin-top:24px">Already have an account? <a href="{{ route('login') }}">Log in</a></p>@endsection
