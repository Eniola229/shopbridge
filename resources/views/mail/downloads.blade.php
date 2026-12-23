@extends('mail.layouts.base')

@section('title', 'Your downloads')

@section('content')
<h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;font-weight:bold;color:#0F172A">Your files are ready</h1>
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">Thank you for buying from <strong>{{ $businessName }}</strong> (order {{ $reference }}).</p>
@foreach ($links as $link)
@include('mail.partials.button', ['url' => $link['url'], 'label' => 'Download '.$link['name']])
@endforeach
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">Each link works {{ $times }} times and expires in {{ $days }} days.</p>
@endsection
