@extends('layouts.site-auth')
@section('title', $state === 'invalid' ? 'This link no longer works' : 'Join '.$invitation->business->name)
@section('flow', 'login')
@section('hello', 'Teams make selling easier.')
@section('content')
@if ($state === 'invalid')
    <p>The invitation has expired, was cancelled or was already used. Ask the business owner to send a new one.</p>
    <a class="pz-btn pz-btn-primary pz-btn-lg pz-btn-block" href="{{ route('home') }}">Go to the home page</a>
@else
    <p>You are invited as <strong>{{ \App\Models\BusinessMember::ROLES[$invitation->role] }}</strong>, using <strong>{{ $invitation->email }}</strong>.</p>
    @if ($state === 'wrong-account')
        <p>You are logged in with a different email. Log out, then open the link again.</p>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="pz-btn pz-btn-primary pz-btn-lg pz-btn-block" type="submit">Log out</button></form>
    @elseif ($state === 'log-in')
        <p>You already have an account. Log in and you will come straight back here.</p>
        <a class="pz-btn pz-btn-primary pz-btn-lg pz-btn-block" href="{{ route('login') }}">Log in</a>
    @else
        <form method="POST" action="{{ route('team.invite.accept', $token) }}" novalidate>@csrf
            @if ($state === 'register')
                <x-sfield name="name" label="Your name" autocomplete="name" required />
                <x-sfield name="password" label="Password" type="password" autocomplete="new-password" hint="At least 10 characters, with upper and lower case letters and a number." required />
                <x-sfield name="password_confirmation" label="Repeat the password" type="password" autocomplete="new-password" required />
                <label class="pz-check"><input type="checkbox" name="terms" value="1" @checked(old('terms'))><span>I accept the <a href="{{ route('legal', 'terms-of-service') }}" target="_blank" rel="noopener">Terms of Service</a>, the <a href="{{ route('legal', 'privacy-policy') }}" target="_blank" rel="noopener">Privacy Policy</a> and the <a href="{{ route('legal', 'acceptable-use-policy') }}" target="_blank" rel="noopener">Acceptable Use Policy</a>.</span></label>
                @error('terms')<div class="pz-err" style="margin-bottom:12px">{{ $message }}</div>@enderror
            @endif
            <button class="pz-btn pz-btn-primary pz-btn-lg pz-btn-block" type="submit">Join the team <x-icon name="arrow-right" /></button>
        </form>
    @endif
@endif
@endsection
