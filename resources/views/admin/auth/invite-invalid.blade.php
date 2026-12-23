@extends('layouts.auth')
@section('title', 'This link no longer works')
@section('content')<p class="mb-0">The invitation was already used, was cancelled, or is older than {{ config('shopbridge.admin.invite_hours') }} hours. Ask a Super Admin to send a new one.</p>@endsection
