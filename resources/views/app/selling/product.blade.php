@extends('layouts.dashboard', ['area' => 'app'])
@section('title', $product->name)
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<p><a href="{{ route('app.selling.index') }}">Back to languages and currencies</a></p>
@if (! $languages && ! $currencies)<div class="alert alert-info">Choose a language or currency first.</div>@else
@if ($languages)<form method="POST" action="{{ route('app.selling.translate', $product) }}" class="mb-3">@csrf<button class="btn btn-outline-primary">Translate empty languages with AI</button></form>@endif
<form method="POST" action="{{ route('app.selling.save', $product) }}">@csrf @method('PUT')
  @foreach ($languages as $l)
    <div class="card"><div class="card-body" @if ($l === 'ar') dir="rtl" @endif>
      <h2 class="h6">{{ \App\Services\Commerce\Selling::LANGUAGES[$l] }}</h2>
      <input class="form-control mb-2" name="t[{{ $l }}][name]" value="{{ $saved[$l]['name'] ?? '' }}" placeholder="{{ $product->name }}" maxlength="190" aria-label="Name">
      <textarea class="form-control mb-2" name="t[{{ $l }}][description]" rows="3" placeholder="{{ $product->description }}" aria-label="Description">{{ $saved[$l]['description'] ?? '' }}</textarea>
      @foreach ($product->variants ?? [] as $i => $v)<input class="form-control mb-2" name="t[{{ $l }}][options][{{ $i }}]" value="{{ $saved[$l]['options'][\App\Services\InventoryService::key($v)] ?? '' }}" placeholder="{{ $v['name'] }}" maxlength="120" aria-label="Option {{ $v['name'] }}">@endforeach
    </div></div>
  @endforeach
  @foreach ($currencies as $c => $rate)
    <div class="card"><div class="card-body">
      <h2 class="h6">Fixed prices in {{ $c }}</h2>
      <p class="small text-body-secondary">Empty means converted at the current rate.</p>
      <label class="form-label">{{ $product->name }}</label>
      <input class="form-control mb-2" type="number" step="0.01" min="0" name="price[{{ $c }}][base]" value="{{ isset($prices[$c]['']) ? $prices[$c][''] / 100 : '' }}" placeholder="{{ number_format($product->price_minor * $rate / 100, 2, '.', '') }}">
      @foreach ($product->variants ?? [] as $i => $v)
        @php $k = \App\Services\InventoryService::key($v); @endphp
        <label class="form-label">{{ $v['name'] }}</label>
        <input class="form-control mb-2" type="number" step="0.01" min="0" name="price[{{ $c }}][{{ $i }}]" value="{{ isset($prices[$c][$k]) ? $prices[$c][$k] / 100 : '' }}" placeholder="{{ number_format(($v['price_minor'] ?? $product->price_minor) * $rate / 100, 2, '.', '') }}">
      @endforeach
    </div></div>
  @endforeach
  <button class="btn btn-primary">Save</button>
</form>
@endif
@endsection
