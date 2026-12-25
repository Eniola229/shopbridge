{{-- Which currency to show prices in. No menu: it comes from the account, then the visitor's country, then (in pricing.js) the device's time zone. --}}
@php
  $user = auth('web')->user();
  $country = \App\Support\VisitorCountry::fromRequest(request()) ?? $user?->country;
  $currency = $user && $user->display_currency && $user->display_currency !== 'USD'
      ? $user->display_currency
      : ($country ? \App\Support\VisitorCountry::currency($country) : '');
@endphp
<p class="sp-local" data-local data-currency="{{ $currency }}" data-rates="{{ json_encode(app(\App\Services\ExchangeRates::class)->all()) }}" hidden>
  Prices shown in <b data-local-code></b> are approximate. You are charged in US dollars and your bank sets the final rate.
  <a href="https://www.exchangerate-api.com" rel="noopener">Rates By Exchange Rate API</a>
</p>
