@extends('mail.layouts.base')

@section('title', 'Your order')

@section('content')
<h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;font-weight:bold;color:#0F172A">Order {{ $reference }}</h1>
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">Your order from <strong>{{ $businessName }}</strong> is now: <strong>{{ $status }}</strong>.</p>
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">Total: {{ $total }}</p>
@endsection
