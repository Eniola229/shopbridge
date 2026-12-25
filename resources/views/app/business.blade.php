@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Business profile')
@section('content')
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body"><form method="POST" action="{{ route('app.business.update') }}">@csrf @method('PUT')
  <label class="form-label" for="logo">Logo</label>
  <img id="logo-preview" alt="Logo" class="d-block mb-2" style="max-height:80px" @if ($business->logo_key) src="{{ rtrim((string) config('r2.public_url'), '/').'/'.$business->logo_key }}" @else hidden @endif>
  <input class="form-control mb-3" type="file" id="logo" accept="image/png,image/jpeg,image/webp">
  <input type="hidden" name="logo_key" id="logo_key" value="{{ old('logo_key', $business->logo_key) }}">
  @foreach (['name' => 'Business name', 'category' => 'Category or industry', 'phone' => 'Phone'] as $f => $l)
    <label class="form-label" for="{{ $f }}">{{ $l }}</label><input class="form-control mb-3" id="{{ $f }}" name="{{ $f }}" value="{{ old($f, $business->{$f}) }}" @required($f === 'name')>
  @endforeach
  @foreach (['description' => 'Description', 'address' => 'Address', 'return_policy' => 'Return policy', 'refund_policy' => 'Refund policy'] as $f => $l)
    <label class="form-label" for="{{ $f }}">{{ $l }}</label><textarea class="form-control mb-3" id="{{ $f }}" name="{{ $f }}" rows="3">{{ old($f, $business->{$f}) }}</textarea>
  @endforeach
  <label class="form-label" for="tax_rates">Tax by country</label>
  <textarea class="form-control" id="tax_rates" name="tax_rates" rows="3" placeholder="NG=7.5&#10;*=0">{{ old('tax_rates', collect($business->taxRates())->map(fn ($v, $k) => $k.'='.$v)->implode("\n")) }}</textarea>
  <div class="form-text mb-3">One per line: two-letter country code, then the percent. Use * for all other countries.</div>
  <label class="form-check"><input class="form-check-input" type="checkbox" name="tax_inclusive" value="1" @checked(old('tax_inclusive', $business->tax_inclusive))> <span class="form-check-label">My prices already include tax</span></label>
  <label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="tax_shipping" value="1" @checked(old('tax_shipping', $business->tax_shipping))> <span class="form-check-label">Charge tax on delivery fees</span></label>
  <label class="form-label" for="delivery_zones">Delivery zones and fees</label>
  <textarea class="form-control" id="delivery_zones" name="delivery_zones" rows="4" placeholder="Lagos | NG | 1500 | 50000&#10;Pickup | * | 0&#10;Abroad | * | 20000">{{ old('delivery_zones', \App\Support\DeliveryZones::text($business->zones())) }}</textarea>
  <div class="form-text mb-3">One per line: name | country codes (or *) | fee | free when the order reaches (optional).</div>
  @if (auth()->user()->isBusinessOwner())<button class="btn btn-primary">Save</button>@endif
</form></div></div>
@endsection
@push('scripts')
<script src="{{ asset('js/uploader.js') }}"></script>
<script>
document.getElementById('logo').addEventListener('change', function () {
  if (!this.files[0]) return;
  window.sbUpload(this.files[0], { presign: @json(route('app.uploads.presign')), complete: @json(route('app.uploads.complete')) }, 'product').then(function (d) {
    document.getElementById('logo_key').value = d.key;
    var img = document.getElementById('logo-preview'); img.src = d.url; img.hidden = false;
  }).catch(function (e) { alert(e.message); });
});
</script>
@endpush
