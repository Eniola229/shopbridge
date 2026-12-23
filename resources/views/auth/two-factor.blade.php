@extends('layouts.site-auth')
@section('title', 'Two-factor code')
@section('flow', 'login')
@section('hello', 'One more step to keep your account safe.')
@section('lead', 'Open your authenticator app and type the 6-digit code.')
@section('content')
<form method="POST" action="{{ route('two-factor.verify') }}" novalidate>@csrf
    <x-sfield name="code" label="6-digit code" autocomplete="one-time-code" inputmode="numeric" maxlength="8" autofocus />
    <button class="pz-btn pz-btn-primary pz-btn-lg pz-btn-block" type="submit">Log in <x-icon name="arrow-right" /></button>
    <details style="margin-top:18px"><summary style="margin-bottom:12px">Lost your phone? Use a recovery code</summary>
        <x-sfield name="recovery_code" label="Recovery code" autocomplete="off" />
        <button class="pz-btn pz-btn-ghost pz-btn-block" type="submit">Use recovery code</button>
    </details>
</form>
@endsection
@section('below')<p style="margin-top:24px"><a href="{{ route('login') }}">Start again</a></p>@endsection
