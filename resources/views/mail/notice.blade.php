@extends('mail.layouts.base')
@section('title', $heading)
@section('content')
<p style="margin:0 0 12px">{!! nl2br(e($text)) !!}</p>
@if ($link)<p><a href="{{ url($link) }}">Open in {{ config('shopbridge.name') }}</a></p>@endif
<p style="font-size:13px;color:#6B7280">You can change which notices you get under Notifications in your account.</p>
@endsection
