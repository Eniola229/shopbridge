@extends('layouts.site')
@section('content')
<article class="pz-section pz-wrap"><p><a href="{{ $back }}">{{ $backLabel }}</a></p><h1>{{ $a->title }}</h1>
@if ($a->type === 'post')<p>{{ \Illuminate\Support\Carbon::parse($a->published_at)->format('j F Y') }}{{ $a->author ? ' by '.$a->author : '' }}{{ $a->category ? ' in '.$a->category : '' }}</p>@endif
@if ($a->cover_url)<img src="{{ $a->cover_url }}" alt="" style="max-width:100%;border-radius:12px">@endif
<div class="pz-rich">{!! \App\Support\RichText::render($a->body, $a->format) !!}</div>
@if ($a->video_url)<p><a class="pz-btn pz-btn-primary" href="{{ $a->video_url }}" rel="noopener" target="_blank">Watch the video</a></p>@endif
</article>
@endsection
