@extends('mail.layouts.base')

@section('title', 'Team invitation')

@section('content')
<h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;font-weight:bold;color:#0F172A">Join {{ $businessName }}</h1>
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">You have been invited to work in <strong>{{ $businessName }}</strong> on {{ config('shopbridge.name') }} as <strong>{{ $roleName }}</strong>.</p>
@include('mail.partials.button', ['url' => $link, 'label' => 'View the invitation'])
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">The link works once and expires on <strong>{{ $expires }}</strong>.</p>
<p style="margin:0;font-size:13px;color:#6B7280">If you were not expecting this, you can ignore it.</p>
@endsection
