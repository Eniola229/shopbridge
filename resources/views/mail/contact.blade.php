@extends('mail.layouts.base')
@section('title', 'Contact form')
@section('content')
<p><strong>{{ $fromName }}</strong> ({{ $fromEmail }}) wrote:</p>
<p style="white-space:pre-wrap">{{ $body }}</p>
@endsection
