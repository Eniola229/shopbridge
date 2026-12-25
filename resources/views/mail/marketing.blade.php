@extends('mail.layouts.base')
@section('title', $heading)
@section('content')
<p style="margin:0 0 12px">{!! nl2br(e($text)) !!}</p>
@endsection
@section('footer')
Sent by {{ $shop }}. <a href="{{ $unsubscribe }}">Stop these emails</a>
@endsection
