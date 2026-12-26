@php(app()->setLocale(request()->query('lang') ?: request()->getPreferredLanguage(['en','fr','es','pt','sw','ar'])))
@php(app()->setLocale(in_array(app()->getLocale(), ['en','fr','es','pt','sw','ar'], true) ? app()->getLocale() : 'en'))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ __('Track your order') }} | {{ $shop->name }}</title>
<link rel="stylesheet" href="{{ asset('css/tokens.css') }}?v=2"><link rel="stylesheet" href="{{ asset('css/marketing.css') }}?v=5">
<style>
.tk{text-align:left;width:100%;max-width:440px;margin:28px auto 0;padding:28px;background:var(--pz-card);border:1px solid var(--pz-line);border-radius:24px;box-shadow:0 18px 40px rgba(15,23,42,.08)}
.tk .pz-input,.tk .pz-select,.tk .pz-textarea{box-sizing:border-box;margin-top:6px;font-weight:400}
.tk label{display:block;font-weight:700;font-size:1rem;margin-bottom:18px}
.tk .pz-textarea{min-height:110px;resize:vertical}
.tk .pz-btn{width:100%}
</style>
@include('partials.shop-brand')
</head>
<body>
<main class="pz-lost"><div>
  <h1>{{ __('Track your order') }}</h1>
  <p>{{ $shop->name }}</p>
  @if ($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
  @if (! $order)
    @if (! empty($missing))<p role="alert">{{ __('We could not find an order with those details.') }}</p>@endif
    <form class="tk" method="POST" action="{{ route('track.find', $shop->id) }}">@csrf
      <label>{{ __('Order reference') }}<input class="pz-input" name="reference" value="{{ old('reference') }}" autocomplete="off" required></label>
      <label>{{ __('Email or phone used for the order') }}<input class="pz-input" name="contact" value="{{ old('contact') }}" required></label>
      <button class="pz-btn pz-btn-primary pz-btn-lg">{{ __('Find order') }}</button>
    </form>
  @else
    <h2>{{ $order->reference }}: {{ ucfirst(str_replace('_', ' ', $order->status)) }}</h2>
    @foreach ($items as $i)<p>{{ $i->quantity }} x {{ $i->name }}</p>@endforeach
    @foreach ($shipments as $s)
      <p>{{ $s->courier }} {{ $s->tracking_number }}
      @if (preg_match('#^https?://#i', (string) $s->tracking_url))<a href="{{ $s->tracking_url }}" rel="noopener noreferrer" target="_blank">{{ __('Follow parcel') }}</a>@endif</p>
    @endforeach
    @if ($return)
      <p>Your {{ $return->type }} request is {{ $return->status }}. {{ $return->reply }}</p>
    @endif
    @if ($canReturn && (! $return || $return->status !== 'open') && in_array($order->status, ['paid', 'processing', 'ready_for_shipment', 'shipped', 'delivered']))
      <form class="tk" method="POST" action="{{ route('track.request', $shop->id) }}">@csrf
        <input type="hidden" name="reference" value="{{ $order->reference }}">
        <input type="hidden" name="contact" value="{{ request('contact') }}">
        <label>{{ __('Request type') }}<select class="pz-select" name="type"><option value="return">{{ __('Return') }}</option><option value="refund">{{ __('Refund') }}</option></select></label>
        <label>{{ __('Reason') }}<textarea class="pz-textarea" name="reason" maxlength="1000" required></textarea></label>
        <button class="pz-btn pz-btn-primary">{{ __('Send request') }}</button>
      </form>
    @endif
  @endif
</div></main>
@include('partials.powered-by')
</body>
</html>
