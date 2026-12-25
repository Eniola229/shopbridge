@extends('layouts.dashboard', ['area' => 'app'])
@section('title', $item->exists ? 'Edit '.$item->name : 'Add booking')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@php
  $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'];
  $weekly = $rules->whereNull('on_date')->keyBy('weekday');
  $dated = $rules->whereNotNull('on_date')->values();
@endphp
<ol class="pz-stepper" id="bk-progress" aria-label="Steps">
  @foreach (['Basics', 'Photos and place', 'Price and capacity', 'Dates and times', 'Rules', 'Review'] as $i => $n)<li><a href="#" data-go="{{ $i }}"><span class="dot">{{ $i + 1 }}</span><span>{{ $n }}</span></a></li>@endforeach
</ol>
<form id="bookable" method="POST" novalidate action="{{ $item->exists ? route('app.bookable.update', $item) : route('app.bookable.store') }}">@csrf @if ($item->exists) @method('PUT') @endif
<div class="card"><div class="card-body">
  <section data-step data-title="Basics">
    <h2 class="h5">What can people book?</h2><p class="text-body-secondary">Start with the name and type.</p>
    <label class="form-label" for="name">Name</label><input class="form-control mb-2" id="name" name="name" required maxlength="190" value="{{ old('name', $item->name) }}">
    <label class="form-label" for="type">Type</label><select class="form-select mb-2" id="type" name="type">@foreach (\App\Models\BookableItem::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('type', $item->type) === $k)>{{ $v }}</option>@endforeach</select>
    <label class="form-label" for="category">Category</label><input class="form-control mb-2" id="category" name="category" maxlength="80" value="{{ old('category', $item->category) }}">
    <label class="form-label" for="description">Description</label><textarea class="form-control mb-2" id="description" name="description">{{ old('description', $item->description) }}</textarea>
  </section>
  <section data-step data-title="Photos and place">
    <h2 class="h5">Photos and place</h2><p class="text-body-secondary">Show it and say where it is.</p>
    @include('partials.photos', ['keys' => old('images', $item->images ?? []), 'purpose' => 'bookable'])
    <label class="form-label mt-3" for="location">Address or location</label><input class="form-control" id="location" name="location" maxlength="255" value="{{ old('location', $item->location) }}">
  </section>
  <section data-step data-title="Price and capacity">
    <h2 class="h5">Price and capacity</h2><p class="text-body-secondary">Leave the price empty if it is free.</p>
    <label class="form-label" for="price">Price (leave empty for free)</label><input class="form-control mb-2" id="price" name="price" type="number" step="0.01" min="0" value="{{ old('price', $item->price_minor ? $item->price_minor / 100 : '') }}">
    <label class="form-label" for="deposit">Deposit, if any</label><input class="form-control mb-2" id="deposit" name="deposit" type="number" step="0.01" min="0" value="{{ old('deposit', $item->deposit_minor ? $item->deposit_minor / 100 : '') }}">
    <label class="form-label" for="capacity">Capacity (rooms, seats or slots)</label><input class="form-control mb-2" id="capacity" name="capacity" type="number" min="1" required value="{{ old('capacity', $item->capacity ?? 1) }}">
  </section>
  <section data-step data-title="Dates and times">
    <h2 class="h5">When can it be booked?</h2><p class="text-body-secondary">Tick open days and set the hours.</p>
    <label class="form-label" for="timezone">Time zone</label><select class="form-select mb-2" id="timezone" name="timezone">@foreach (timezone_identifiers_list() as $tz)<option @selected(old('timezone', $item->timezone ?: auth('web')->user()->timezone ?: 'UTC') === $tz)>{{ $tz }}</option>@endforeach</select>
    <label class="form-label" for="duration">Length of one booking in minutes (rooms are booked by the night)</label><input class="form-control mb-3" id="duration" name="duration_minutes" type="number" min="5" max="1440" required value="{{ old('duration_minutes', $item->duration_minutes ?? 60) }}">
    <p class="small">For rooms, the start time is check-in and check-out time.</p>
    @foreach ($days as $n => $label)
      @php $r = $weekly->get($n); @endphp
      <div class="row g-2 mb-1 align-items-center">
        <div class="col-4"><label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="weekly[{{ $n }}][on]" value="1" @checked(old("weekly.$n.on", $r ? 1 : 0))> <span class="form-check-label">{{ $label }}</span></label></div>
        <div class="col-4"><input class="form-control" type="time" name="weekly[{{ $n }}][starts]" value="{{ old("weekly.$n.starts", $r?->starts ?? '09:00') }}" aria-label="{{ $label }} from"></div>
        <div class="col-4"><input class="form-control" type="time" name="weekly[{{ $n }}][ends]" value="{{ old("weekly.$n.ends", $r?->ends ?? '17:00') }}" aria-label="{{ $label }} to"></div>
      </div>
    @endforeach
    <h2 class="h6 mt-3">Particular dates (these replace the weekly hours that day)</h2>
    @for ($i = 0; $i < $dated->count() + 4; $i++)
      @php $r = $dated->get($i); @endphp
      <div class="row g-2 mb-1">
        <div class="col-4"><input class="form-control" type="date" name="dates[{{ $i }}][date]" value="{{ old("dates.$i.date", $r ? substr($r->on_date, 0, 10) : '') }}" aria-label="Date"></div>
        <div class="col-4"><input class="form-control" type="time" name="dates[{{ $i }}][starts]" value="{{ old("dates.$i.starts", $r?->starts) }}" aria-label="From"></div>
        <div class="col-4"><input class="form-control" type="time" name="dates[{{ $i }}][ends]" value="{{ old("dates.$i.ends", $r?->ends) }}" aria-label="To"></div>
      </div>
    @endfor
  </section>
  <section data-step data-title="Rules">
    <h2 class="h5">Rules</h2><p class="text-body-secondary">Say what customers should know before booking.</p>
    <label class="form-label" for="rules">Rules</label><textarea class="form-control mb-2" id="rules" name="rules">{{ old('rules', $item->rules) }}</textarea>
    <label class="form-label" for="cancel">Cancellation policy</label><textarea class="form-control mb-2" id="cancel" name="cancellation_policy">{{ old('cancellation_policy', $item->cancellation_policy) }}</textarea>
  </section>
  <section data-step data-title="Review and publish">
    <h2 class="h5">Check and publish</h2><p class="text-body-secondary">Publish it, or keep it as a draft.</p>
    <dl data-review></dl>
  </section>
  </div>
  <div class="card-footer d-flex justify-content-between flex-wrap gap-2">
    <button type="button" class="btn btn-outline-secondary" data-back>Back</button>
    <span>
      <button type="submit" class="btn btn-outline-secondary" name="status" value="draft" data-draft formnovalidate>Save draft</button>
      <button type="button" class="btn btn-primary" data-next>Next <x-icon name="arrow-right" /></button>
      <button type="submit" class="btn btn-primary" name="status" value="active" data-save hidden><x-icon name="check" /> {{ $item->exists && $item->status === 'active' ? 'Save booking' : 'Publish booking' }}</button>
    </span>
  </div>
</div>
</form>
@endsection
@push('scripts')
<script>
(function () {
  var form = document.getElementById('bookable'), steps = Array.from(form.querySelectorAll('[data-step]')), at = 0;
  var dots = Array.from(document.querySelectorAll('#bk-progress li'));
  function show(n) {
    at = n;
    steps.forEach(function (s, i) { s.hidden = i !== n; });
    dots.forEach(function (d, i) { d.className = i < n ? 'done' : (i === n ? 'current' : ''); });
    form.querySelector('[data-back]').disabled = n === 0;
    form.querySelector('[data-next]').hidden = n === steps.length - 1;
    form.querySelector('[data-save]').hidden = n !== steps.length - 1;
    var review = form.querySelector('[data-review]');
    review.textContent = '';
    ['name', 'type', 'category', 'location', 'price', 'deposit', 'capacity', 'timezone'].forEach(function (k) {
      var dt = document.createElement('dt'), dd = document.createElement('dd');
      dt.textContent = k.charAt(0).toUpperCase() + k.slice(1); dd.textContent = form.elements[k].value || (k === 'price' ? 'Free' : 'Not set');
      review.append(dt, dd);
    });
  }
  // Shows the first step up to n with a bad field, so nothing invalid is skipped.
  function valid(n) {
    for (var i = 0; i <= n; i++) {
      var bad = Array.from(steps[i].querySelectorAll('input,select,textarea')).find(function (f) { return !f.checkValidity(); });
      if (bad) { show(i); bad.reportValidity(); return false; }
    }
    return true;
  }
  function go(n) { if (n <= at || valid(n - 1)) show(n); }
  form.querySelector('[data-next]').onclick = function () { go(at + 1); };
  form.querySelector('[data-back]').onclick = function () { show(at - 1); };
  dots.forEach(function (d, i) { d.querySelector('a').onclick = function (e) { e.preventDefault(); go(i); }; });
  form.addEventListener('submit', function (e) {
    // A draft only needs a name.
    if (e.submitter && e.submitter.hasAttribute('data-draft')) {
      if (!form.elements.name.value.trim()) { e.preventDefault(); show(0); form.elements.name.reportValidity(); }
    } else if (!valid(steps.length - 1)) { e.preventDefault(); }
  });
  form.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && at < steps.length - 1) { e.preventDefault(); go(at + 1); } });
  show(0);
})();
</script>
@endpush
