@extends('layouts.site')
@section('content')
@include('partials.page-media', ['key' => 'legal.hero', 'label' => 'Legal'])
<section class="pz-section pz-wrap"><div class="pz-prose"><h1>{{ $doc['title'] }}</h1>
@isset($doc['version'])<p>Version {{ $doc['version'] }}, effective {{ $doc['date']->format('j F Y') }}</p>@endisset
@foreach ($doc['sections'] as [$heading, $text])
    @if ($heading !== '')<h2>{{ $heading }}</h2>@endif
    @foreach (preg_split('/\R{2,}/', $text) as $para)@if (trim($para) !== '')<p>{!! nl2br(e($para)) !!}</p>@endif @endforeach
@endforeach
</div></section>
@endsection
