@extends('mail.layouts.base')

@section('title', 'Your plan')

@section('content')
<h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;font-weight:bold;color:#0F172A">Hello {{ $name }}</h1>
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">Your plan was successfully changed to <strong>{{ $plan }}</strong> on {{ $date }}.</p>
<p style="margin:0;font-size:15px;color:#0F172A">You can now enjoy the features and benefits included in your updated plan. Thank you for choosing us!</p>
@endsection
