@extends('mail.layouts.base')

@section('title', $heading)

@section('content')
<h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;font-weight:bold;color:#0F172A">{{ $heading }}</h1>
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">{{ $line }}</p>
@include('mail.partials.button', ['url' => $link, 'label' => 'Open the conversation'])
@endsection
