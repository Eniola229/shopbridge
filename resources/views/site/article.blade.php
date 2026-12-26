@extends('layouts.site')
@push('head')<link rel="stylesheet" href="{{ asset('css/content.css') }}?v=1">@endpush
@section('content')
<article class="pz-wrap ct-body" style="padding-top:40px"><div class="ct-read">
<p class="ct-crumb"><a href="{{ $back }}">{{ $backLabel }}</a></p><h1>{{ $a->title }}</h1>
@if ($a->type === 'post')<p class="ct-muted">{{ \Illuminate\Support\Carbon::parse($a->published_at)->format('j F Y') }}{{ $a->author ? ' by '.$a->author : '' }}{{ $a->category ? ' in '.$a->category : '' }}</p>
@elseif ($a->summary)<p class="pz-lead ct-muted">{{ $a->summary }}</p>@endif
@if ($a->cover_url)<img class="ct-cover" src="{{ $a->cover_url }}" alt="">@endif
<div class="pz-rich">{!! \App\Support\RichText::render($a->body, $a->format) !!}</div>
@if ($a->video_url)<p><a class="pz-btn pz-btn-primary" href="{{ $a->video_url }}" rel="noopener" target="_blank">Watch the video</a></p>@endif
@if (! empty($related) && $related->isNotEmpty())<nav class="ct-next" aria-label="Related guides"><h2 class="ct-h2">More about {{ $a->category }}</h2><ul class="ct-list">@foreach ($related as $r)<li><a href="{{ route('help.article', $r->slug) }}"><strong>{{ $r->title }}</strong><span>{{ $r->summary }}</span></a></li>@endforeach</ul></nav>@endif
@if ($a->type === 'help')<p class="ct-next">Did not find your answer? <a href="{{ route('contact') }}">Contact us</a>.</p>@endif
</div></article>
@endsection
