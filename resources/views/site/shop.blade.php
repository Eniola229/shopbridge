<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $shop->name }}</title>
<link rel="stylesheet" href="{{ asset('css/tokens.css') }}?v=2">
@include('partials.shop-brand')
</head>
<body>
<header class="sx-nav">
  <a class="sx-brand" href="#top">
    @if ($shop->logo_key)<img src="{{ \App\Services\Ai\Media\MediaPipeline::url($shop->logo_key) }}" alt="">@else<span>{{ mb_strtoupper(mb_substr($shop->name, 0, 1)) }}</span>@endif
    <strong>{{ $shop->name }}</strong>
  </a>
  <input type="search" id="sx-search" placeholder="{{ __('Search products') }}" aria-label="{{ __('Search products') }}">
  @if (count($currencies) > 1 || count($languages) > 1)
    <form class="sx-pick" method="GET" action="{{ route('shop.show', $shop->id) }}">
      @if (request('table'))<input type="hidden" name="table" value="{{ request('table') }}">@endif
      @if (count($languages) > 1)<select name="lang" aria-label="{{ __('Language') }}" onchange="this.form.submit()">@foreach ($languages as $l)<option value="{{ $l }}" @selected($l === $lang)>{{ \App\Services\Commerce\Selling::LANGUAGES[$l] }}</option>@endforeach</select>@endif
      @if (count($currencies) > 1)<select name="currency" aria-label="{{ __('Currency') }}" onchange="this.form.submit()">@foreach ($currencies as $c)<option value="{{ $c }}" @selected($c === $currency)>{{ $c }}</option>@endforeach</select>@endif
    </form>
  @endif
  @if ($canOrder)<a class="sx-cart" href="#cart" aria-label="{{ __('Your cart') }}">🛒 <b id="sx-count">0</b></a>@endif
</header>
<section class="sx-hero" id="top">
  <h1>{{ $shop->name }}</h1>
  @if ($description = $text['description'] ?? $shop->description)<p>{{ $description }}</p>@endif
</section>
<main class="sx">
  @if (session('done'))<p class="sx-msg" role="status">{{ session('done') }}</p>@endif
  @if ($errors->any())<p class="sx-msg sx-bad" role="alert">{{ $errors->first() }}</p>@endif
  <form method="POST" action="{{ route('shop.order', $shop->id) }}">@csrf
    <input type="hidden" name="table" value="{{ old('table', request('table')) }}">
    <input type="hidden" name="currency" value="{{ $currency }}"><input type="hidden" name="lang" value="{{ $lang }}">
    <div class="sx-grid">
    @forelse ($products as $p)
      @foreach ($p->variants ?: [null] as $v)
        @php
          $key = $v ? \App\Http\Controllers\ShopController::variantKey($v) : null;
          $field = $p->id.($v ? '|'.$key : '');
          $tr = $translated[$p->id] ?? [];
          $name = (($tr['name'] ?? null) ?: $p->name).($v ? ' ('.($tr['options'][$key] ?? $v['name'] ?? '').')' : '');
          $amount = $rate ? \App\Services\Commerce\Selling::price($p, $key, $currency, $rate) : ($v['price_minor'] ?? $p->price_minor);
          $bulk = $rate ? (int) round($p->wholesale_price_minor * $rate) : $p->wholesale_price_minor;
          $many = $wholesale && $p->wholesale_price_minor && ! $p->wholesale_approved_only;
        @endphp
        <article class="sx-card" data-name="{{ $name }}" data-price="{{ $amount }}">
          <div class="sx-photo">@if ($p->imageUrl())<img src="{{ $p->imageUrl() }}" alt="{{ $name }}" loading="lazy">@else<span>🛍️</span>@endif</div>
          <div class="sx-info">
            <h3>{{ $name }}</h3>
            @if ($about = ($tr['description'] ?? null) ?: $p->description)<p class="sx-about">{{ \Illuminate\Support\Str::limit($about, 140) }}</p>@endif
            <p class="sx-price">{{ $currency }} {{ number_format($amount / 100, 2) }}</p>
            @if ($many)<small>{{ __(':qty or more: :price each', ['qty' => $p->wholesale_min_qty, 'price' => $currency.' '.number_format($bulk / 100, 2)]) }}</small>@endif
            @if ($canOrder)
              <div class="sx-qty">
                <button type="button" data-step="-1" aria-label="-">−</button>
                <input type="number" name="q[{{ $field }}]" min="0" max="{{ $many ? 1000 : 20 }}" value="{{ old('q')[$field] ?? 0 }}" aria-label="{{ __('Quantity') }}">
                <button type="button" data-step="1" aria-label="+">+</button>
              </div>
              <button type="button" class="sx-add" data-step="1">{{ __('Add to cart') }}</button>
            @endif
          </div>
        </article>
      @endforeach
    @empty
      <div class="sx-empty"><span>🛍️</span><p>{{ __('Nothing is on sale yet.') }}</p></div>
    @endforelse
    </div>
    @if ($canOrder && $products->isNotEmpty())
    <section class="sx-box" id="cart">
      <h2>{{ __('Your cart') }}</h2>
      <ul id="sx-lines" data-empty="{{ __('Your cart is empty.') }}"></ul>
      <p class="sx-total">{{ __('Subtotal') }}: <b>{{ $currency }} <span id="sx-sum">0.00</span></b></p>
      <div class="sx-fields">
        <input name="name" value="{{ old('name') }}" placeholder="{{ __('Your name') }}" aria-label="{{ __('Your name') }}" required>
        <input type="email" name="email" value="{{ old('email') }}" placeholder="{{ __('Email') }}" aria-label="{{ __('Email') }}" required>
        <input name="phone" value="{{ old('phone') }}" placeholder="{{ __('Phone') }}" aria-label="{{ __('Phone') }}">
        <input name="country" value="{{ old('country') }}" maxlength="2" placeholder="{{ __('Country code, for example NG') }}" aria-label="{{ __('Country code') }}" required>
        <input name="code" value="{{ old('code') }}" maxlength="40" placeholder="{{ __('Discount code (optional)') }}" aria-label="{{ __('Discount code (optional)') }}">
        @if ($giftCards)<input name="gift_card" value="{{ old('gift_card') }}" maxlength="20" placeholder="{{ __('Gift card code (optional)') }}" aria-label="{{ __('Gift card code') }}">@endif
      </div>
      <button class="sx-add">{{ __('Place order') }}</button>
    </section>
    @endif
  </form>
  <div class="sx-extras">
  @foreach ($soldOut as $p)
    <form method="POST" action="{{ route('shop.wait', $shop->id) }}">@csrf
      <input type="hidden" name="product_id" value="{{ $p->id }}"><input type="hidden" name="lang" value="{{ $lang }}">
      <p>{{ __(':name is sold out.', ['name' => ($translated[$p->id]['name'] ?? null) ?: $p->name]) }}</p>
      <p><input name="name" placeholder="{{ __('Your name') }}" aria-label="{{ __('Your name') }}" required> <input type="email" name="email" placeholder="{{ __('Email') }}" aria-label="{{ __('Email') }}" required>
      <button class="pz-btn pz-btn-primary">{{ __('Email me when it is back') }}</button></p>
    </form>
  @endforeach
  @foreach ($subscribable as $p)
    <form method="POST" action="{{ route('shop.subscribe', $shop->id) }}">@csrf
      <input type="hidden" name="product_id" value="{{ $p->id }}"><input type="hidden" name="lang" value="{{ $lang }}">
      <p><strong>{{ __('Subscribe: :name', ['name' => ($translated[$p->id]['name'] ?? null) ?: $p->name]) }}</strong>, {{ __(\App\Services\Commerce\Subscribers::EVERY[$p->subscribe_every]) }}. {{ __('We email a payment link each time; nothing is charged automatically.') }}</p>
      @if ($p->variants)<p><select name="variant" aria-label="{{ __('Option') }}">@foreach ($p->variants as $v)<option value="{{ \App\Http\Controllers\ShopController::variantKey($v) }}">{{ $v['name'] ?? '' }}, {{ $p->currency }} {{ number_format(($v['price_minor'] ?? $p->price_minor) / 100, 2) }}</option>@endforeach</select></p>@endif
      <p><input type="number" name="quantity" min="1" max="20" value="1" aria-label="{{ __('Quantity') }}" style="width:5rem"> <input name="name" placeholder="{{ __('Your name') }}" aria-label="{{ __('Your name') }}" required> <input type="email" name="email" placeholder="{{ __('Email') }}" aria-label="{{ __('Email') }}" required> <input name="country" maxlength="2" placeholder="{{ __('Country code') }}" aria-label="{{ __('Country code') }}" required></p>
      <button class="pz-btn pz-btn-primary">{{ __('Subscribe and pay') }}</button>
    </form>
  @endforeach
  @if ($sellCards)
    <form method="POST" action="{{ route('shop.giftcard', $shop->id) }}">@csrf
      <p><strong>{{ __('Buy a gift card') }}</strong></p>
      <p><input type="number" name="amount" min="1" step="0.01" placeholder="{{ __('Amount in :currency', ['currency' => $shop->currency]) }}" aria-label="{{ __('Amount in :currency', ['currency' => $shop->currency]) }}" required></p>
      <p><input name="name" placeholder="{{ __('Your name') }}" aria-label="{{ __('Your name') }}" required> <input type="email" name="email" placeholder="{{ __('Your email') }}" aria-label="{{ __('Your email') }}" required></p>
      <p><input name="recipient_name" placeholder="{{ __('Their name') }}" aria-label="{{ __('Their name') }}"> <input type="email" name="recipient_email" placeholder="{{ __('Their email') }}" aria-label="{{ __('Their email') }}" required></p>
      <p><input name="message" maxlength="500" placeholder="{{ __('Message (optional)') }}" aria-label="{{ __('Message (optional)') }}"></p>
      <button class="pz-btn pz-btn-primary">{{ __('Pay for gift card') }}</button>
    </form>
  @endif
  </div>
</main>
<footer class="sx-foot">
  <strong>{{ $shop->name }}</strong>
  @foreach (['Phone' => $shop->phone, 'Address' => $shop->address, 'Returns' => $text['return_policy'] ?? $shop->return_policy, 'Refunds' => $text['refund_policy'] ?? $shop->refund_policy] as $label => $value)
    @if ($value)<p><b>{{ __($label) }}:</b> {{ $value }}</p>@endif
  @endforeach
</footer>
<script>
(function () {
  var cards = [].slice.call(document.querySelectorAll('.sx-card')), list = document.getElementById('sx-lines');
  function draw() {
    var count = 0, sum = 0;
    if (list) list.textContent = '';
    cards.forEach(function (c) {
      var i = c.querySelector('input[type=number]'), n = i ? +i.value : 0;
      if (!n) return;
      count += n; sum += n * c.dataset.price;
      if (list) { var li = document.createElement('li'); li.textContent = n + ' × ' + c.dataset.name; list.appendChild(li); }
    });
    if (list && !count) { var e = document.createElement('li'); e.textContent = list.dataset.empty; list.appendChild(e); }
    var b = document.getElementById('sx-count'), t = document.getElementById('sx-sum');
    if (b) b.textContent = count;
    if (t) t.textContent = (sum / 100).toFixed(2);
  }
  cards.forEach(function (c) {
    var i = c.querySelector('input[type=number]');
    if (!i) return;
    i.addEventListener('input', draw);
    c.querySelectorAll('[data-step]').forEach(function (b) {
      b.addEventListener('click', function () { i.value = Math.max(0, Math.min(+i.max, +i.value + +b.dataset.step)); draw(); });
    });
  });
  document.getElementById('sx-search').addEventListener('input', function () {
    var q = this.value.toLowerCase();
    cards.forEach(function (c) { c.hidden = c.dataset.name.toLowerCase().indexOf(q) < 0; });
  });
  draw();
})();
</script>
@include('partials.powered-by')
</body>
</html>
