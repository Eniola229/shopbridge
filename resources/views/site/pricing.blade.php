@extends('layouts.site')
@section('content')
<section class="pz-section pz-wrap pz-center">
  <span class="pz-chip"><x-icon name="tag" /> Pricing</span>
  <h1>Plans that grow with you</h1>
  <p class="pz-lead">Prices in US dollars. Online subscription payment opens in a later release.</p>
  <div><span class="pz-switch" role="group" aria-label="Billing period">
    <a class="{{ $interval === 'month' ? 'on' : '' }}" href="{{ route('pricing') }}">Monthly</a>
    <a class="{{ $interval === 'year' ? 'on' : '' }}" href="{{ route('pricing', ['interval' => 'year']) }}">Yearly <span class="pz-save">Save 20%</span></a>
  </span></div>
  <div class="pz-plans">
    @foreach ($plans as $p)
      @php $full = $p['monthly'] * 12; $price = $interval === 'year' ? (int) round($full * (100 - $p['discount']) / 100) : $p['monthly']; @endphp
      <div class="pz-plan pz-reveal {{ $p['badge'] ? 'pop' : '' }}">
        <div class="pz-plan-top"><h3>{{ $p['name'] }}</h3>@if ($p['badge'])<span class="pz-badge">{{ $p['badge'] }}</span>@endif</div>
        <div class="pz-price">${{ number_format($price / 100) }}<small> / {{ $interval === 'year' ? 'year' : 'month' }}</small></div>
        @if ($interval === 'year')<div class="pz-plan-sub"><span class="pz-old">${{ number_format($full / 100) }}</span> <span class="pz-save">Save {{ $p['discount'] }}%</span></div>@endif
        <p class="pz-plan-desc">{{ $p['description'] }}</p>
        <a class="pz-btn {{ $p['badge'] ? 'pz-btn-primary' : 'pz-btn-dark' }} pz-btn-block" href="{{ route('register') }}">Get started</a>
        <div class="pz-plan-inc">What's included</div>
        <ul>@foreach ($p['items'] as $line)<li>{{ $line }}</li>@endforeach</ul>
      </div>
    @endforeach
  </div>
</section>
<section class="pz-section pz-wrap"><h2 class="pz-center">Questions</h2><div class="pz-faq" style="margin-top:24px">@foreach ($c['faq'] as [$q, $a])<details><summary>{{ $q }}</summary><p>{{ $a }}</p></details>@endforeach</div></section>
@endsection
