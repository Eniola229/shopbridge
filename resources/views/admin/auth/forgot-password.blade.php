@extends('layouts.auth')
@section('title', 'Reset admin password')
@section('content')
<form method="POST" action="{{ route('admin.password.email') }}" novalidate>@csrf
    <x-field name="email" label="Email" type="email" required autofocus />
    <div class="d-grid"><button class="btn btn-lg btn-primary" type="submit">Send reset link</button></div>
</form>
@endsection
@section('below')<div class="text-center mb-3"><a href="{{ route('admin.login') }}">Back to log in</a></div>@endsection
