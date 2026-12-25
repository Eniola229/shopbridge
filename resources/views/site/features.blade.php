@extends('layouts.site')
@section('content')
@include('partials.page-media', ['key' => 'features.hero', 'label' => 'Features'])
<section class="pz-section pz-wrap pz-center"><span class="pz-chip"><x-icon name="layers" /> Features</span><h1>Everything to sell through conversations</h1><p class="pz-lead">Products, orders, chat and promotion, released in stages.</p></section>
@include('partials.channels')
<section class="pz-wrap">
  @foreach ($c['panels'] as $p)
    <div class="pz-panel pz-reveal t{{ $p['tint'] }}"><h2>{{ $p['title'] }}</h2><p class="pz-lead">{{ $p['lead'] }}</p><a class="pz-btn pz-btn-dark" href="{{ route('feature', $p['slug']) }}">See how it works</a></div>
  @endforeach
</section>
<section class="pz-section pz-wrap">
  <h2 class="pz-center">Everything else inside</h2>
  <div class="pz-grid-3" style="margin-top:24px">
    @foreach (\Illuminate\Support\Arr::except($c['features'], \Illuminate\Support\Arr::pluck($c['panels'], 'slug')) as $slug => $f)
      <a class="pz-card pz-reveal" href="{{ route('feature', $slug) }}" style="text-decoration:none;color:inherit"><h3>{{ $f['chip'] }}</h3><p>{{ $f['intro'] }}</p><span class="pz-more">Read more <x-icon name="arrow-right" /></span></a>
    @endforeach
  </div>
</section>
@endsection
