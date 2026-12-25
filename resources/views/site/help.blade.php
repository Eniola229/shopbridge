@extends('layouts.site')
@section('content')
@include('partials.page-media', ['key' => 'help.hero', 'label' => 'Help'])
<section class="pz-section pz-wrap pz-center"><span class="pz-chip"><x-icon name="circle-help" /> Help</span><h1>How can we help?</h1><p class="pz-lead">Guides and quick answers in plain words.</p>
<form method="GET" action="{{ route('help') }}"><input class="pz-input" name="q" value="{{ $term }}" placeholder="Search help" aria-label="Search help"> <button class="pz-btn pz-btn-primary">Search</button></form></section>
<section class="pz-wrap">
@forelse ($articles as $topic => $list)<h2>{{ $topic }}</h2><ul>@foreach ($list as $a)<li><a href="{{ route('help.article', $a->slug) }}">{{ $a->title }}</a>: {{ $a->summary }}</li>@endforeach</ul>@empty<p>No guides match that search.</p>@endforelse
</section>
@if ($faqs->isNotEmpty())<section class="pz-wrap"><h2>Common questions</h2><div class="pz-faq">@foreach ($faqs as $f)<details name="faq"><summary>{{ $f->title }}</summary><div class="pz-rich">{!! \App\Support\RichText::render($f->body, $f->format) !!}</div></details>@endforeach</div></section>@endif
<section class="pz-wrap"><div class="pz-cta pz-reveal"><x-mascot :size="110" mood="wave" /><h2>Still stuck?</h2><p>Write to us and we will reply by email.</p><a class="pz-btn pz-btn-primary pz-btn-lg" href="{{ route('contact') }}">Contact us</a></div></section>
@include('partials.channels', ['guide' => true])
@endsection
