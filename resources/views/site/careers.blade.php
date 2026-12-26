@extends('layouts.site')
@push('head')<link rel="stylesheet" href="{{ asset('css/content.css') }}?v=1">@endpush
@section('content')
<section class="ct-head"><div class="pz-wrap"><h1>Help businesses sell through conversation</h1><p>Work with us on the tools shop owners use to answer customers, take orders and get paid.</p></div></section>
@include('partials.page-media', ['key' => 'careers.hero', 'label' => 'Careers'])
<section class="pz-wrap ct-body"><h2 class="ct-h2">Open roles</h2>
@forelse ($jobs as $j)<a class="ct-role" href="{{ route('careers.job', $j->slug) }}"><div><h2>{{ $j->title }}</h2><p class="ct-muted">{{ collect([$j->category, $j->location])->filter()->join(', ') }}</p><p>{{ $j->summary }}</p></div><span class="pz-btn pz-btn-ghost">View role</span></a>
@empty<div class="ct-empty"><x-mascot :size="90" mood="wave" /><h2>There are no open roles right now</h2><p class="ct-muted">Check back later, or tell us about yourself.</p><a class="pz-btn pz-btn-primary" href="{{ route('contact') }}">Contact us</a></div>@endforelse
</section>
@endsection
