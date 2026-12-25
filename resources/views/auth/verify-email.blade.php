@extends('layouts.site-auth')
@section('title', 'Check your email')
@section('flow', 'signup')
@section('step', '2')
@section('hello', 'Go check your inbox. I will wait right here!')
@section('lead', 'We sent a confirmation link to '.auth('web')->user()->email.'. Open it to start.')
@section('content')
@if (session('error'))<p role="alert">{{ session('error') }}</p>@endif
<form method="POST" action="{{ route('verification.send') }}">@csrf<button class="pz-btn pz-btn-primary pz-btn-lg pz-btn-block" type="submit">Send the link again</button></form>
<form method="POST" action="{{ route('logout') }}" style="margin-top:12px">@csrf<button class="pz-btn pz-btn-ghost pz-btn-lg pz-btn-block" type="submit">Log out</button></form>
@endsection
