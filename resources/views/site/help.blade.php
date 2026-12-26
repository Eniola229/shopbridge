@extends('layouts.site')
@push('head')<link rel="stylesheet" href="{{ asset('css/content.css') }}?v=1">@endpush
@section('content')
@php
  $order = ['Getting started', 'Online store', 'Products', 'Orders', 'Payments', 'Shipping', 'Bookings', 'Messaging', 'AI', 'Marketing', 'Customers', 'Account and team', 'Billing', 'Troubleshooting'];
  $topics = $articles->sortBy(fn ($l, $t) => ($i = array_search($t, $order)) === false ? 99 : $i);
@endphp
<section class="ct-head"><div class="pz-wrap"><h1>How can we help?</h1><p>Guides for setting up your shop, selling and getting paid.</p>
<form class="ct-search" method="GET" action="{{ route('help') }}" role="search"><input class="pz-input" type="search" name="q" value="{{ $term }}" placeholder="Try “payment link” or “WhatsApp”" aria-label="Search help"><button class="pz-btn pz-btn-primary">Search</button></form></div></section>
@include('partials.page-media', ['key' => 'help.hero', 'label' => 'Help'])
<section class="pz-wrap ct-body">
@if ($term !== '')<p>Results for “{{ $term }}”. <a href="{{ route('help') }}">Clear search</a></p>@endif
@if ($topics->isNotEmpty())
<div class="ct-help">
  <nav class="ct-topics" aria-label="Help topics">@foreach ($topics as $topic => $list)<a href="#{{ \Illuminate\Support\Str::slug($topic ?: 'other') }}">{{ $topic ?: 'Other' }}</a>@endforeach</nav>
  <div>@foreach ($topics as $topic => $list)
    <section class="ct-topic" id="{{ \Illuminate\Support\Str::slug($topic ?: 'other') }}"><h2>{{ $topic ?: 'Other' }}</h2>
    <ul class="ct-list">@foreach ($list as $a)<li><a href="{{ route('help.article', $a->slug) }}"><strong>{{ $a->title }}</strong><span>{{ $a->summary }}</span></a></li>@endforeach</ul></section>
  @endforeach</div>
</div>
@else
<div class="ct-empty"><h2>No guides match that search</h2><p class="ct-muted">Try a shorter word, or <a href="{{ route('contact') }}">ask us</a>.</p></div>
@endif
</section>
@if ($faqs->isNotEmpty())<section class="pz-wrap"><h2 class="ct-h2 pz-center">Common questions</h2><div class="pz-faq">@foreach ($faqs as $f)<details name="faq"><summary>{{ $f->title }}</summary><div class="pz-rich">{!! \App\Support\RichText::render($f->body, $f->format) !!}</div></details>@endforeach</div></section>@endif
<section class="pz-wrap"><div class="pz-cta"><x-mascot :size="110" mood="wave" /><h2>Still stuck?</h2><p>Write to us and we will reply by email.</p><a class="pz-btn pz-btn-primary pz-btn-lg" href="{{ route('contact') }}">Contact us</a></div></section>
@include('partials.channels', ['guide' => true])
@endsection
