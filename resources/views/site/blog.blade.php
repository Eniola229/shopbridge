@extends('layouts.site')
@push('head')<link rel="alternate" type="application/rss+xml" title="Blog" href="{{ route('blog.rss') }}">@endpush
@section('content')
@include('partials.page-media', ['key' => 'blog.hero', 'label' => 'Blog'])
<section class="pz-section pz-wrap"><h1>Blog</h1>
<p><a href="{{ route('blog') }}">All</a>@foreach ($categories as $cat) | <a href="{{ route('blog', ['category' => $cat]) }}">{{ $cat }}</a>@endforeach | <a href="{{ route('blog.rss') }}">RSS</a></p>
@forelse ($posts as $p)<article>@if ($p->cover_url)<img src="{{ $p->cover_url }}" alt="" style="max-width:100%;border-radius:12px">@endif<h2><a href="{{ route('blog.post', $p->slug) }}">{{ $p->title }}</a></h2><p>{{ $p->summary }}</p></article>@empty<p>No posts yet.</p>@endforelse
{{ $posts->links() }}</section>
@endsection
