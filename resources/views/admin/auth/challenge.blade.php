@extends('layouts.auth')
@section('title', 'Two-factor code')
@section('lead', 'Open your authenticator app and enter the 6-digit code.')
@section('content')
<form method="POST" action="{{ route('admin.2fa.verify') }}" novalidate>@csrf
    <x-field name="code" label="6-digit code" autocomplete="one-time-code" inputmode="numeric" maxlength="8" autofocus />
    <div class="d-grid mb-3"><button class="btn btn-lg btn-primary" type="submit">Log in</button></div>
    <details><summary class="mb-2">Lost your phone? Use a recovery code</summary>
        <x-field name="recovery_code" label="Recovery code" autocomplete="off" />
        <div class="d-grid"><button class="btn btn-outline-secondary" type="submit">Use recovery code</button></div>
    </details>
</form>
@endsection
@section('below')<div class="text-center mb-3"><a href="{{ route('admin.login') }}">Start again</a></div>@endsection
