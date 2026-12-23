@extends('layouts.site')
@section('content')
<section class="pz-section pz-wrap"><div class="pz-prose"><h1>{{ $doc['title'] }}</h1>
@foreach ($doc['sections'] as [$heading, $text])<h2>{{ $heading }}</h2><p>{{ $text }}</p>@endforeach
</div></section>
@endsection
