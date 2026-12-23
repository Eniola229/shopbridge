@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Set up two-factor')
@section('content')
<div class="card" style="max-width:560px"><div class="card-body">
<ol class="ps-3">
  <li class="mb-2">Install an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password or Authy).</li>
  <li class="mb-2">Scan this picture with the app.<div class="pz-qr text-center my-3">{!! $qr !!}</div>
    <div class="small text-body-secondary">Cannot scan? Type this key: <span class="pz-code user-select-all">{{ $secret }}</span></div></li>
  <li class="mb-3">Type the 6-digit code the app shows.</li>
</ol>
<form method="POST" action="{{ route('app.two-factor.confirm') }}" novalidate>@csrf
  <x-field name="code" label="6-digit code" autocomplete="one-time-code" inputmode="numeric" maxlength="8" required />
  <button class="btn btn-primary" type="submit">Turn on two-factor</button>
  <a class="btn btn-outline-secondary" href="{{ route('app.profile') }}">Cancel</a>
</form>
</div></div>
@endsection
