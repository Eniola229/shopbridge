@extends('layouts.site')
@push('head')<link rel="stylesheet" href="{{ asset('css/pricing.css') }}?v=3">@endpush
@push('scripts')<script src="{{ asset('js/pricing.js') }}?v=2" defer></script>@endpush
@section('content')
@include('partials.page-media', ['key' => 'pricing.hero', 'label' => 'Pricing'])
<div class="sp" data-pricing data-interval="{{ $interval }}">
  <section class="pz-section pz-wrap pz-center" style="padding-bottom:36px">
    <span class="pz-chip"><x-icon name="tag" /> Pricing</span>
    <h1>Plans that grow with you</h1>
    <p class="pz-lead">You are charged in US dollars. Pay monthly, or pay for a year and keep more of your money.</p>
    @include('partials.pricing-switch')
    @include('partials.plan-cards', ['mode' => 'site'])
  </section>
  <section class="pz-wrap">@include('partials.compare', ['mode' => 'site'])</section>
</div>
@if ($faqs->isNotEmpty())<section class="pz-section pz-wrap"><h2 class="pz-center">Questions</h2><div class="pz-faq" style="margin-top:24px">@foreach ($faqs as $f)<details><summary>{{ $f->title }}</summary><div class="pz-rich">{!! \App\Support\RichText::render($f->body, $f->format) !!}</div></details>@endforeach</div></section>@endif
@endsection
