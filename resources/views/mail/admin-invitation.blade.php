@extends('mail.layouts.base')

@section('title', 'You are invited')

@section('content')
  <h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;font-weight:bold;color:#0F172A">
    You are invited, {{ $name }}
  </h1>

  <p style="margin:0 0 14px;font-size:15px;color:#0F172A">
    You've been invited to join the {{ config('shopbridge.name') }} admin team as
    <strong>{{ $roleName }}</strong>.
  </p>

  @include('mail.partials.button', [
    'url'   => $link,
    'label' => 'Accept the invitation',
  ])

  <p style="margin:0 0 14px;font-size:15px;color:#0F172A">
    You'll choose a password and set up two-factor authentication.
    The link can only be used once and expires on <strong>{{ $expires }}</strong>.
  </p>

  <p style="margin:0;font-size:13px;color:#6B7280">
    If you weren't expecting this invitation, you can safely ignore this mail.
  </p>
@endsection