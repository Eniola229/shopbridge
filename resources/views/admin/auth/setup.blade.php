@extends('layouts.auth')
@section('title', 'Set up two-factor')
@section('lead', 'Admin accounts need a second step. It takes one minute.')
@section('content')
<ol class="ps-3">
    <li class="mb-2">Install an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password or Authy).</li>
    <li class="mb-2">Scan this picture with the app.
        <div class="pz-qr text-center my-3">{!! $qr !!}</div>
        <div class="small text-body-secondary">Cannot scan? Type this key into the app: <span class="pz-code user-select-all">{{ $secret }}</span></div></li>
    <li class="mb-3">Type the 6-digit code the app shows.</li>
</ol>
<form method="POST" action="{{ route('admin.2fa.confirm') }}" novalidate>@csrf
    <x-field name="code" label="6-digit code" autocomplete="one-time-code" inputmode="numeric" maxlength="8" required />
    <div class="d-grid"><button class="btn btn-lg btn-primary" type="submit">Turn on two-factor</button></div>
</form>
@endsection
