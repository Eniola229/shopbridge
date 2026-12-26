@extends('layouts.site')
@push('head')<link rel="stylesheet" href="{{ asset('css/content.css') }}?v=1">@endpush
@push('head')<link rel="alternate" type="application/rss+xml" title="Blog" href="{{ route('blog.rss') }}">@endpush
@section('content')
<section class="ct-head"><div class="pz-wrap"><h1>Blog</h1><p>News and guides for people who sell through chat.</p></div></section>
@include('partials.page-media', ['key' => 'blog.hero', 'label' => 'Blog'])
<section class="pz-wrap ct-body">
<nav class="ct-filters" aria-label="Blog categories">
  <a href="{{ route('blog') }}" @if (! request('category')) aria-current="page" @endif>All</a>
  @foreach ($categories as $cat)<a href="{{ route('blog', ['category' => $cat]) }}" @if (request('category') === $cat) aria-current="page" @endif>{{ $cat }}</a>@endforeach
  <a href="{{ route('blog.rss') }}">RSS feed</a>
</nav>
@if ($posts->count())
<div class="ct-posts">@foreach ($posts as $p)
  <article class="ct-post {{ $loop->first && $posts->onFirstPage() ? 'is-lead' : '' }}">
    <a href="{{ route('blog.post', $p->slug) }}" tabindex="-1" aria-hidden="true">@if ($p->cover_url)<img src="{{ $p->cover_url }}" alt="" loading="lazy">@else<span class="ct-ph"></span>@endif</a>
    <div><h2 class="ct-title"><a href="{{ route('blog.post', $p->slug) }}">{{ $p->title }}</a></h2><p class="ct-muted">{{ $p->summary }}</p><p class="ct-muted"><small>{{ \Illuminate\Support\Carbon::parse($p->published_at)->format('j F Y') }}</small></p></div>
  </article>
@endforeach</div>
@if ($posts->hasPages())<nav class="ct-pages" aria-label="Pages"><span>@if (! $posts->onFirstPage())<a class="pz-btn pz-btn-ghost" href="{{ $posts->previousPageUrl() }}">Newer posts</a>@endif</span><span>@if ($posts->hasMorePages())<a class="pz-btn pz-btn-ghost" href="{{ $posts->nextPageUrl() }}">Older posts</a>@endif</span></nav>@endif
@else<div class="ct-empty"><h2>No posts yet</h2><p class="ct-muted">Visit the <a href="{{ route('help') }}">help centre</a> for guides.</p></div>@endif
</section>
@endsection
