{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
<rss version="2.0"><channel><title>{{ \App\Support\Brand::name() }} blog</title><link>{{ route('blog') }}</link><description>News and guides</description>
@foreach ($posts as $p)<item><title>{{ $p->title }}</title><link>{{ route('blog.post', $p->slug) }}</link><guid>{{ route('blog.post', $p->slug) }}</guid><pubDate>{{ \Illuminate\Support\Carbon::parse($p->published_at)->toRssString() }}</pubDate><description>{{ $p->summary }}</description></item>
@endforeach</channel></rss>
