@php
  $brand = \App\Support\Brand::name();
  $trialDays = $trialUsed ? 0 : (int) $plans->max('trial_days');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Choose your plan | {{ $brand }}</title>
<link rel="icon" href="{{ \App\Support\Brand::favicon() ?: 'data:,' }}">
<link rel="stylesheet" href="{{ asset('css/tokens.css') }}?v=2"><link rel="stylesheet" href="{{ asset('css/marketing.css') }}?v=4"><link rel="stylesheet" href="{{ asset('css/pz-delight.css') }}?v=2"><link rel="stylesheet" href="{{ asset('css/pricing.css') }}?v=4"><link rel="stylesheet" href="{{ asset('css/choose.css') }}?v=1">
<script>try{var t=localStorage.getItem('pagezo_color_mode')||localStorage.getItem('pz_theme');if(t==='light'||t==='dark'){document.documentElement.setAttribute('data-theme',t)}}catch(e){}</script>
</head>
<body class="ch">
<div class="sp" data-pricing data-interval="{{ $interval }}">
  <div class="ch-hero">
    <nav class="ch-bar pz-wrap">
      <span class="ch-brand"><x-brand /></span>
      <span class="ch-links">
        @if ($hadPlan)<a href="{{ route('app.dashboard') }}">View my data</a>@endif
        <form method="POST" action="{{ route('logout') }}">@csrf<button><x-icon name="log-out" /> Log out</button></form>
      </span>
    </nav>
    <header class="pz-wrap ch-intro">
      <div class="ch-pip"><x-mascot :size="132" mood="wave" /></div>
      <div class="ch-words">
        <span class="ch-bubble">{{ $hadPlan ? 'Welcome back! Your shop is waiting.' : 'Hi, I am Pip. You are nearly there!' }}</span>
        <h1>{{ $hadPlan ? 'Pick a plan and carry on selling' : 'One step left: pick your plan' }}</h1>
        <p>{{ $hadPlan ? 'You can still look at your data. Choose a plan to make changes again.' : 'Choose the size that fits your business today. You can move up later.' }}</p>
        @if ($trialDays)<p class="ch-trial"><x-icon name="sparkles" /> Try it free for up to {{ $trialDays }} days</p>@endif
      </div>
    </header>
    @unless ($hadPlan)
    <ol class="ch-steps" aria-label="Your steps">
      <li class="done"><b><x-icon name="check" /></b><span>Account made</span></li>
      <li class="now" aria-current="step"><b>2</b><span>Pick a plan</span></li>
      <li><b><x-icon name="rocket" /></b><span>Start selling</span></li>
    </ol>
    @endunless
  </div>

  <main class="pz-wrap ch-main">
    @foreach (['status' => '', 'error' => 'bad'] as $key => $tone)@if (session($key))<div class="ch-alert {{ $tone }}" role="alert">{{ session($key) }}</div>@endif @endforeach
    @if ($errors->any())<div class="ch-alert bad" role="alert">{{ $errors->first() }}</div>@endif
    @if (! $owner)<div class="ch-alert bad">Only the business owner can choose a plan.</div>@endif

    @include('partials.pricing-switch')
    @include('partials.plan-cards', ['mode' => 'billing'])

    <ul class="ch-trust">
      <li><x-icon name="shield-check" /><span><strong>Secure payment</strong>You pay on Bachs, in US dollars.</span></li>
      <li><x-icon name="rotate-ccw" /><span><strong>Room to grow</strong>Change your plan later from Billing.</span></li>
      <li><x-icon name="tag" /><span><strong>Best price wins</strong>If an offer and a coupon both apply, you get the lower price.</span></li>
    </ul>

    @include('partials.compare', ['mode' => 'billing'])

    @php $faqs = \App\Support\HelpCentre::faqs('billing'); @endphp
    @if ($faqs->isNotEmpty())
    <section class="ch-faq">
      <h2>Before you choose</h2>
      <div class="pz-faq">
        @foreach ($faqs as $f)<details><summary>{{ $f->title }}</summary><div class="pz-rich">{!! \App\Support\RichText::render($f->body, $f->format) !!}</div></details>@endforeach
      </div>
    </section>
    @endif

    @if ($sub && $owner && $sub->bachs_customer_id)<form method="POST" action="{{ route('app.billing.portal') }}" class="ch-manage">@csrf<button class="pz-btn pz-btn-ghost">Manage billing</button></form>@endif
    <div class="ch-history">@include('app.billing.history')</div>
  </main>
</div>
<script src="{{ asset('js/pricing.js') }}?v=2" defer></script>
<script src="{{ asset('js/pz-delight.js') }}" defer></script>
@include('support.standalone')
@include('partials.tracking')
</body>
</html>
