@extends('mail.layouts.base')

@section('title', 'Welcome')

@section('content')
<h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;font-weight:bold;color:#0F172A">Welcome, {{ $name }}</h1>
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">Your account is ready. The next step is to pick a plan and setup your shop, one short step at a time.</p>
@include('mail.partials.button', ['url' => route('app.dashboard'), 'label' => 'Open my dashboard'])
<p style="margin:0;font-size:13px;color:#6B7280">You are receiving this because an account was created with this address.</p>
@endsection
