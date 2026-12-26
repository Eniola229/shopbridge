@php $brand = \App\Support\Brand::name(); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<noscript><meta http-equiv="refresh" content="5"></noscript>
<title>Confirming payment | {{ $brand }}</title>
<link rel="icon" href="{{ \App\Support\Brand::favicon() ?: 'data:,' }}">
<link rel="stylesheet" href="{{ asset('css/tokens.css') }}?v=2"><link rel="stylesheet" href="{{ asset('css/marketing.css') }}?v=3"><link rel="stylesheet" href="{{ asset('css/pz-delight.css') }}?v=2"><link rel="stylesheet" href="{{ asset('css/choose.css') }}?v=1">
<script>try{var t=localStorage.getItem('pagezo_color_mode')||localStorage.getItem('pz_theme');if(t==='light'||t==='dark'){document.documentElement.setAttribute('data-theme',t)}}catch(e){}</script>
</head>
<body class="ch">
<div class="ch-hero">
  <nav class="ch-bar pz-wrap">
    <span class="ch-brand"><x-brand /></span>
    <span class="ch-links">
      <form method="POST" action="{{ route('logout') }}">@csrf<button><x-icon name="log-out" /> Log out</button></form>
    </span>
  </nav>
  <header class="pz-wrap ch-intro">
    <div class="ch-pip"><x-mascot :size="132" mood="wave" /></div>
    <div class="ch-words">
      <span class="ch-bubble">Hang tight, I am checking!</span>
      <h1>Confirming your payment</h1>
      <p role="status">This page checks again every few seconds and moves on by itself.</p>
    </div>
  </header>
  @unless ($hadPlan)
  <ol class="ch-steps" aria-label="Your steps">
    <li class="done"><b><x-icon name="check" /></b><span>Account made</span></li>
    <li class="now" aria-current="step"><b>2</b><span>Confirm payment</span></li>
    <li><b><x-icon name="rocket" /></b><span>Start selling</span></li>
  </ol>
  @endunless
</div>

<main class="pz-wrap ch-main" style="text-align:center">
  @if ($slow)<div class="ch-alert bad" role="alert">This is taking longer than usual. If you have paid, please do not pay again. Contact us and we will check it.</div>@endif
  <p style="margin-top:24px">You can set up your business while we confirm.</p>
  <p style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap">
    <a class="pz-btn pz-btn-primary" href="{{ route('app.setup') }}">Continue with business setup</a>
    <a class="pz-btn pz-btn-ghost" href="{{ route('app.billing.plans') }}">Back to plans</a>
  </p>
</main>
@include('support.standalone')
<script>
/* Keep checking the payment, but never reload over an open chat. */
setInterval(function () { if (!document.querySelector('.sp-panel:not([hidden])')) location.reload(); }, 5000);
</script>
@include('partials.tracking')
</body>
</html>
