@extends('mail.layouts.base')
@section('title', $heading)
@section('content')
{{-- Cleaned by App\Support\RichText, with the reader's details already escaped. --}}
{!! $body !!}
@endsection
@section('footer')
You get this because you use {{ config('shopbridge.name') }}. <a href="{{ $unsubscribe }}">Unsubscribe</a>
@endsection
