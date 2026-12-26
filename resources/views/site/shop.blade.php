<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ __('Order') }} | {{ $shop->name }}</title>
<link rel="stylesheet" href="{{ asset('css/tokens.css') }}?v=2"><link rel="stylesheet" href="{{ asset('css/marketing.css') }}">
</head>
<body>
<main class="pz-lost"><div>
  <h1>{{ $shop->name }}</h1>
  @if (count($currencies) > 1 || count($languages) > 1)
    <form method="GET" action="{{ route('shop.show', $shop->id) }}">
      @if (request('table'))<input type="hidden" name="table" value="{{ request('table') }}">@endif
      @if (count($languages) > 1)<select name="lang" aria-label="{{ __('Language') }}">@foreach ($languages as $l)<option value="{{ $l }}" @selected($l === $lang)>{{ \App\Services\Commerce\Selling::LANGUAGES[$l] }}</option>@endforeach</select>@endif
      @if (count($currencies) > 1)<select name="currency" aria-label="{{ __('Currency') }}">@foreach ($currencies as $c)<option value="{{ $c }}" @selected($c === $currency)>{{ $c }}</option>@endforeach</select>@endif
      <button class="pz-btn">{{ __('Show') }}</button>
    </form>
  @endif
  @if ($description = $text['description'] ?? $shop->description)<p>{{ $description }}</p>@endif
  @if (session('done'))<p role="status">{{ session('done') }}</p>@endif
  @if ($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
  <form method="POST" action="{{ route('shop.order', $shop->id) }}">@csrf
    <input type="hidden" name="table" value="{{ old('table', request('table')) }}">
    <input type="hidden" name="currency" value="{{ $currency }}"><input type="hidden" name="lang" value="{{ $lang }}">
    @forelse ($products as $p)
      @foreach ($p->variants ?: [null] as $v)
        @php
          $key = $v ? \App\Http\Controllers\ShopController::variantKey($v) : null;
          $field = $p->id.($v ? '|'.$key : '');
          $tr = $translated[$p->id] ?? [];
          $name = ($tr['name'] ?? null) ?: $p->name;
          $option = $v ? ($tr['options'][$key] ?? $v['name'] ?? '') : '';
          $amount = $rate ? \App\Services\Commerce\Selling::price($p, $key, $currency, $rate) : ($v['price_minor'] ?? $p->price_minor);
          $bulkPrice = $rate ? (int) round($p->wholesale_price_minor * $rate) : $p->wholesale_price_minor;
        @endphp
        @if ($loop->first && $p->imageUrl())<img src="{{ $p->imageUrl() }}" alt="{{ $name }}" loading="lazy" style="max-width:100%;width:240px;border-radius:12px">@endif
        @if ($loop->first && ($about = ($tr['description'] ?? null) ?: $p->description))<p><small>{{ \Illuminate\Support\Str::limit($about, 300) }}</small></p>@endif
        <p><label>{{ $name }}{{ $v ? ' ('.$option.')' : '' }}, {{ $currency }} {{ number_format($amount / 100, 2) }}
          @if ($canOrder)<input type="number" name="q[{{ $field }}]" min="0" max="{{ $wholesale && $p->wholesale_price_minor && ! $p->wholesale_approved_only ? 1000 : 20 }}" value="{{ old('q')[$field] ?? 0 }}" style="width:5rem">@endif</label>
          @if ($loop->first && $wholesale && $p->wholesale_price_minor && ! $p->wholesale_approved_only)<br><small>{{ __(':qty or more: :price each', ['qty' => $p->wholesale_min_qty, 'price' => $currency.' '.number_format($bulkPrice / 100, 2)]) }}</small>@endif</p>
      @endforeach
    @empty
      <p>{{ __('Nothing is on sale yet.') }}</p>
    @endforelse
    @if ($canOrder)
    <p><input name="name" value="{{ old('name') }}" placeholder="{{ __('Your name') }}" aria-label="{{ __('Your name') }}" required></p>
    <p><input type="email" name="email" value="{{ old('email') }}" placeholder="{{ __('Email') }}" aria-label="{{ __('Email') }}" required></p>
    <p><input name="phone" value="{{ old('phone') }}" placeholder="{{ __('Phone') }}" aria-label="{{ __('Phone') }}"></p>
    <p><input name="country" value="{{ old('country') }}" maxlength="2" placeholder="{{ __('Country code, for example NG') }}" aria-label="{{ __('Country code') }}" required></p>
    <p><input name="code" value="{{ old('code') }}" maxlength="40" placeholder="{{ __('Discount code (optional)') }}" aria-label="{{ __('Discount code (optional)') }}"></p>
    @if ($giftCards)<p><input name="gift_card" value="{{ old('gift_card') }}" maxlength="20" placeholder="{{ __('Gift card code (optional)') }}" aria-label="{{ __('Gift card code') }}"></p>@endif
    <button class="pz-btn pz-btn-primary pz-btn-lg">{{ __('Place order') }}</button>
    @endif
  </form>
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
  @foreach (['Phone' => $shop->phone, 'Address' => $shop->address, 'Returns' => $text['return_policy'] ?? $shop->return_policy, 'Refunds' => $text['refund_policy'] ?? $shop->refund_policy] as $label => $value)
    @if ($value)<p><strong>{{ __($label) }}:</strong> {{ $value }}</p>@endif
  @endforeach
</div></main>
@if (\App\Services\Commerce\Gate::allows($shop->id, 'web_chat') && \App\Models\ChannelConnection::where(['channel' => 'web', 'status' => 'active'])->exists())
  <script src="{{ asset('js/chat-button.js') }}" data-chat="{{ route('chat.frame', ['business' => $shop->id, 'lang' => $lang]) }}" data-label="{{ __('Chat with us') }}"></script>
@endif
</body>
</html>
