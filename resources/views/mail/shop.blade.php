@extends('mail.layouts.base')
@section('title', $heading)
@section('content')
<p style="margin:0 0 12px">{!! nl2br(e($text)) !!}</p>
@if ($link)<p><a href="{{ $link }}">{{ $linkLabel }}</a></p>@endif
@endsection
