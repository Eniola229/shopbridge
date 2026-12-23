@extends('mail.layouts.base')

@section('title', 'Confirm email')

@section('content')
<h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;font-weight:bold;color:#0F172A">Confirm your new email, {{ $name }}</h1>
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">Open the link to use this address for your {{ config('shopbridge.name') }} account. You may be asked to log in first.</p>
@include('mail.partials.button', ['url' => $link, 'label' => 'Confirm this email'])
<p style="margin:0;font-size:13px;color:#6B7280">The link expires in 24 hours. If you did not ask for this, ignore it and nothing changes.</p>
@endsection
