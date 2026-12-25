@extends('mail.layouts.base')

@section('title', 'AI spending is close to its cap')

@section('content')
<h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;font-weight:bold;color:#0F172A">AI spending is close to its cap</h1>
<p style="margin:0 0 14px;font-size:15px;color:#0F172A">{{ $line }} When the cap is reached, AI stops until the next period.</p>
@include('mail.partials.button', ['url' => $link, 'label' => 'Open AI usage'])
@endsection
