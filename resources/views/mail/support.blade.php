@extends('mail.layouts.base')
@section('title', $title)
@section('content')
<p style="white-space:pre-wrap">{{ $text }}</p>
<p><a href="{{ $link }}">Open the chat</a></p>
@endsection
