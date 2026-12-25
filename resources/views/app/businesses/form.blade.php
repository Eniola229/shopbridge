@extends('layouts.dashboard', ['area' => 'app'])
@section('title', $business->exists ? 'Edit business' : 'Add a business')
@section('content')
@php
  $names = ['Basics', 'Logo', 'Location', 'Tax', 'Policies', 'Review'];
  $owner = ! $business->exists || auth()->user()->isBusinessOwner();
  $box = fn ($f, $l) => '<div class="col-12"><label class="form-label" for="'.$f.'">'.e($l).'</label><textarea class="form-control" id="'.$f.'" name="'.$f.'" rows="4" maxlength="5000">'.e(old($f, $business->{$f})).'</textarea></div>';
@endphp
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<ol class="pz-stepper" id="bz-progress" aria-label="Steps">
  @foreach ($names as $i => $n)<li><a href="#" data-go="{{ $i }}"><span class="dot">{{ $i + 1 }}</span><span>{{ $n }}</span></a></li>@endforeach
</ol>
<form id="bz" method="POST" action="{{ $business->exists ? route('app.business.update') : route('app.business.store') }}" novalidate>
  @csrf @if ($business->exists) @method('PUT') @endif
  <div class="card"><div class="card-body">
    <section data-step>
      <h2 class="h5">What is your business?</h2>
      <div class="row g-3">
        <div class="col-md-8"><label class="form-label" for="name">Business name</label><input class="form-control form-control-lg" id="name" name="name" maxlength="190" required value="{{ old('name', $business->name) }}"></div>
        <div class="col-md-4"><label class="form-label" for="category">Category or industry</label><input class="form-control form-control-lg" id="category" name="category" maxlength="80" value="{{ old('category', $business->category) }}"></div>
        <div class="col-md-4"><label class="form-label" for="phone">Phone</label><input class="form-control" id="phone" name="phone" maxlength="40" value="{{ old('phone', $business->phone) }}"></div>
        {!! $box('description', 'Description') !!}
      </div>
    </section>
    <section data-step hidden>
      <h2 class="h5">Add your logo</h2><p class="text-body-secondary">JPG, PNG or WebP. You can skip this.</p>
      <img id="logo-preview" alt="Logo" class="d-block mb-2 rounded-3" style="max-height:120px" @if (old('logo_key', $business->logo_key)) src="{{ rtrim((string) config('r2.public_url'), '/').'/'.old('logo_key', $business->logo_key) }}" @else hidden @endif>
      <input class="form-control" type="file" id="logo" data-purpose="product" accept="image/png,image/jpeg,image/webp">
      <input type="hidden" name="logo_key" id="logo_key" value="{{ old('logo_key', $business->logo_key) }}">
      <div class="small mt-2" id="logo-status" role="status"></div>
    </section>
    <section data-step hidden>
      <h2 class="h5">Where are you, and where do you deliver?</h2>
      <div class="row g-3">
        {!! $box('address', 'Address') !!}
        <div class="col-12"><label class="form-label" for="delivery_zones">Delivery zones and fees</label>
          <textarea class="form-control" id="delivery_zones" name="delivery_zones" rows="4" placeholder="Lagos | NG | 1500 | 50000&#10;Pickup | * | 0">{{ old('delivery_zones', \App\Support\DeliveryZones::text($business->zones())) }}</textarea>
          <div class="form-text">One per line: name | country codes (or *) | fee | free when the order reaches (optional).</div></div>
      </div>
    </section>
    <section data-step hidden>
      <h2 class="h5">Tax</h2>
      <label class="form-label" for="tax_rates">Tax by country</label>
      <textarea class="form-control" id="tax_rates" name="tax_rates" rows="3" placeholder="NG=7.5&#10;*=0">{{ old('tax_rates', collect($business->taxRates())->map(fn ($v, $k) => $k.'='.$v)->implode("\n")) }}</textarea>
      <div class="form-text mb-3">One per line: two-letter country code, then the percent. Use * for all other countries.</div>
      <label class="form-check"><input class="form-check-input" type="checkbox" name="tax_inclusive" value="1" @checked(old('tax_inclusive', $business->tax_inclusive))> <span class="form-check-label">My prices already include tax</span></label>
      <label class="form-check"><input class="form-check-input" type="checkbox" name="tax_shipping" value="1" @checked(old('tax_shipping', $business->tax_shipping))> <span class="form-check-label">Charge tax on delivery fees</span></label>
    </section>
    <section data-step hidden>
      <h2 class="h5">Your promises to customers</h2>
      <div class="row g-3">{!! $box('return_policy', 'Return policy') !!}{!! $box('refund_policy', 'Refund policy') !!}</div>
    </section>
    <section data-step hidden>
      <h2 class="h5">Check and save</h2>
      <dl class="row mb-0" id="bz-review"></dl>
    </section>
  </div>
  <div class="card-footer d-flex justify-content-between">
    <button type="button" class="btn btn-outline-secondary" id="back">Back</button>
    <span>
      <button type="button" class="btn btn-primary" id="next">Next <x-icon name="arrow-right" /></button>
      @if ($owner)<button type="submit" class="btn btn-primary" id="save" hidden><x-icon name="check" /> Save business</button>@endif
    </span>
  </div></div>
</form>
@endsection
@push('scripts')
<script src="{{ asset('js/uploader.js') }}" defer></script>
<script>
(function () {
  var form = document.getElementById('bz'), steps = form.querySelectorAll('[data-step]'), dots = document.querySelectorAll('#bz-progress li');
  var back = document.getElementById('back'), next = document.getElementById('next'), save = document.getElementById('save');
  var editing = @json($business->exists), current = 0, busy = false;
  function $(id) { return document.getElementById(id); }
  function show(n) {
    current = n;
    steps.forEach(function (s, i) { s.hidden = i !== n; });
    dots.forEach(function (d, i) { d.className = i < n ? 'done' : (i === n ? 'current' : ''); });
    var last = n === steps.length - 1;
    back.disabled = n === 0; next.hidden = last;
    if (save) save.hidden = !(last || editing);
    if (!last) return;
    var box = $('bz-review'); box.textContent = '';
    [['Name', 'name'], ['Category', 'category'], ['Phone', 'phone'], ['Address', 'address'], ['Delivery zones', 'delivery_zones'], ['Tax', 'tax_rates'], ['Logo', 'logo_key']].forEach(function (r) {
      var dt = document.createElement('dt'), dd = document.createElement('dd'), v = $(r[1]).value.trim();
      dt.className = 'col-sm-3'; dd.className = 'col-sm-9'; dd.style.whiteSpace = 'pre-line';
      dt.textContent = r[0]; dd.textContent = r[1] === 'logo_key' ? (v ? 'Added' : 'None') : (v || 'None');
      box.append(dt, dd);
    });
  }
  // The name is the only required field.
  function go(n) {
    if (busy) return;
    if (n > 0 && !$('name').value.trim()) { show(0); $('name').reportValidity(); return; }
    show(n);
  }
  next.onclick = function () { go(current + 1); };
  back.onclick = function () { if (!busy) show(current - 1); };
  dots.forEach(function (d, i) { d.querySelector('a').onclick = function (e) { e.preventDefault(); go(i); }; });
  form.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.tagName === 'INPUT' && current < steps.length - 1) { e.preventDefault(); go(current + 1); }
  });
  form.addEventListener('submit', function (e) {
    if (busy || !$('name').value.trim()) { e.preventDefault(); go(0); }
  });
  $('logo').addEventListener('change', function () {
    if (!this.files[0]) return;
    busy = true; $('logo-status').textContent = 'Uploading...';
    window.sbUpload(this.files[0], { presign: @json(route('app.uploads.presign')), complete: @json(route('app.uploads.complete')) }, 'product')
      .then(function (d) { $('logo_key').value = d.key; $('logo-preview').src = d.url; $('logo-preview').hidden = false; $('logo-status').textContent = 'Added.'; })
      .catch(function (err) { $('logo-status').textContent = err.message; })
      .then(function () { busy = false; });
  });
  show(0);
})();
</script>
@endpush
