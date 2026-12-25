@extends('mail.layouts.base')

@section('title', 'Your account')

@section('content')
<h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;font-weight:bold;color:#0F172A">Hello {{ $name }}</h1>
@if ($suspended)
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">Your account was suspended on {{ $date }} and you have been signed out.</p>
<p style="margin:0 0 14px;font-size:15px;color:#0F172A"><strong>Reason:</strong> {{ $reason }}</p>
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">Nothing has been deleted. Contact support if you think this is a mistake.</p>
@else
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">Your account was reactivated on {{ $date }}. You can log in again.</p>
@endif
@endsection
