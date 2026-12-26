@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Languages and currencies')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('app.selling.update') }}">@csrf @method('PUT')
<div class="card"><div class="card-body">
  <h2 class="h5">Currencies</h2>
  <p class="small text-body-secondary">Your shop currency is {{ $shop->currency }}. Leave a rate empty to use the daily rate, or type how many of that currency equal 1 {{ $shop->currency }}. Check that your payment provider accepts each currency you add.
    {{ $quota['currency'] === 0 ? 'Your plan does not include this.' : ($quota['currency'] === null ? '' : 'Your plan allows '.$quota['currency'].'.') }} <a href="https://www.exchangerate-api.com">Rates By Exchange Rate API</a></p>
  @foreach ($daily as $code => $rate)
    <div class="row g-2 mb-1 align-items-center">
      <label class="form-check col-md-2"><input class="form-check-input" type="checkbox" name="currencies[]" value="{{ $code }}" @checked(array_key_exists($code, $chosen))><span class="form-check-label">{{ $code }}</span></label>
      <div class="col-md-3"><input class="form-control form-control-sm" type="number" step="any" min="0" name="rates[{{ $code }}]" value="{{ $chosen[$code] ?? '' }}" placeholder="{{ $rate ? round($rate, 6) : 'No daily rate yet' }}" aria-label="Rate for {{ $code }}"></div>
    </div>
  @endforeach
</div></div>
<div class="card"><div class="card-body">
  <h2 class="h5">Store page languages</h2>
  <p class="small text-body-secondary">English is always on. {{ $quota['language'] === 0 ? 'Your plan does not include this.' : ($quota['language'] === null ? '' : 'Your plan allows '.$quota['language'].' more.') }}</p>
  @foreach (\App\Services\Commerce\Selling::LANGUAGES as $code => $label)
    @continue($code === 'en')
    <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="languages[]" value="{{ $code }}" @checked(in_array($code, $languages, true))><span class="form-check-label">{{ $label }}</span></label>
  @endforeach
  @foreach ($languages as $code)
    <details class="border rounded-4 p-3 mt-2"><summary>Shop text in {{ \App\Services\Commerce\Selling::LANGUAGES[$code] }}</summary>
      @foreach (['description' => 'Description', 'return_policy' => 'Return policy', 'refund_policy' => 'Refund policy'] as $f => $l)
        <label class="form-label mt-2">{{ $l }}</label><textarea class="form-control" name="texts[{{ $code }}][{{ $f }}]" rows="3" placeholder="{{ $shop->{$f} }}" @if ($code === 'ar') dir="rtl" @endif>{{ $texts[$code][$f] ?? '' }}</textarea>
      @endforeach
    </details>
  @endforeach
  <div><button class="btn btn-primary mt-3">Save</button></div>
</div></div>
</form>
<div class="card"><div class="card-body">
  <h2 class="h5">Product translations and prices</h2>
  @forelse ($products as $p)<div class="d-flex justify-content-between border-bottom py-2"><span>{{ $p->name }}</span><a href="{{ route('app.selling.product', $p) }}">Edit</a></div>
  @empty<x-empty title="No products yet" text="Add a product first." />@endforelse
  {{ $products->links() }}
</div></div>
@endsection
