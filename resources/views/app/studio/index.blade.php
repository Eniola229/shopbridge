@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'AI Studio')
@section('content')
@php
  $C = \App\Http\Controllers\App\StudioController::class;
  $left = $limit === null ? null : max(0, $limit - $used);
@endphp
<link rel="stylesheet" href="{{ asset('css/studio.css') }}?v=1">
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<form class="st" method="POST" action="{{ route('app.studio.make') }}" id="st">@csrf
  <aside class="st-panel">
    @include('app.studio.head', ['tab' => 'pictures'])
    <div class="st-scroll">
      <details open><summary>Styles</summary><div class="st-grid">
        @foreach ($C::STYLES as $k => [$label, , $colours])
          <label class="st-tile" style="--c:{{ $colours }}"><input type="radio" name="style" value="{{ $k }}" data-chip="{{ $label }}" @checked(old('style', 'realistic') === $k)><span>{{ $label }}</span></label>
        @endforeach
      </div></details>
      <details open><summary>What to make</summary><div class="st-pills">
        @foreach ($C::PRESETS as $k => [$label, $needs])
          <label><input type="radio" name="preset" value="{{ $k }}" data-chip="{{ $label }}" @checked(old('preset', 'photo') === $k)><span>{{ $label }}{{ $needs ? ' (needs a picture)' : '' }}</span></label>
        @endforeach
      </div></details>
    </div>
  </aside>
  <div class="st-main">
    <section class="st-canvas">
      @if ($media->isEmpty())
        <div class="st-empty"><x-icon name="image-plus" /><h2>Get started</h2><p>Pick a style from the panel, or describe what you want in the prompt box.</p></div>
      @else
        <div class="st-results">
          @foreach ($media as $m)
            <div>
        @if ($m->status === 'ready')<a href="{{ \App\Services\Ai\Media\MediaPipeline::url($m->result_key) }}" target="_blank" rel="noopener"><img class="img-fluid rounded" alt="Made {{ $m->created_at->format('j M H:i') }}" src="{{ \App\Services\Ai\Media\MediaPipeline::url($m->result_key) }}"></a>
        @elseif ($m->status === 'failed')<div class="border rounded p-2 small text-danger">{{ $m->error }}</div>
        @else<div class="border rounded p-3 small text-center" data-pending>Being made...</div>@endif
            </div>
          @endforeach
        </div>
      @endif
      <div class="st-chips" id="st-chips" aria-live="polite"></div>
    </section>
    <div class="st-prompt">
      <textarea name="prompt" rows="2" maxlength="1500" aria-label="Describe your picture" placeholder="Describe your picture, or pick options from the panel">{{ old('prompt') }}</textarea>
      <img id="pic-preview" alt="Chosen picture" hidden>
      <input type="hidden" name="source" id="source" value="{{ old('source') }}">
      <div class="st-row">
        <details class="st-menu"><summary><x-icon name="layers" /> <b id="st-count">1</b><span class="visually-hidden">shapes chosen</span></summary><div>
          @foreach ($C::SHAPES as $shape)<label><input type="checkbox" name="shapes[]" value="{{ $shape }}" @checked(in_array($shape, old('shapes', ['1:1'])))> {{ $shape }}</label>@endforeach
          <small>Up to 4. Each shape counts as one picture.</small></div></details>
        <span class="st-gap"></span>
        <a class="st-pill" href="{{ route('app.billing.plans') }}" title="{{ $used }} used this billing month">{{ $left === null ? 'No limit' : $left.' left' }}</a>
        <label class="st-btn" title="Add a starting picture"><x-icon name="paperclip" /><span class="visually-hidden">Add a starting picture</span><input class="visually-hidden" type="file" id="pic" accept="image/png,image/jpeg,image/webp" data-library="product"></label>
        <button class="st-btn st-send" aria-label="Make"><x-icon name="arrow-up" /></button>
      </div>
    </div>
  </div>
</form>
@if ($media->isNotEmpty())<p class="small text-body-secondary mt-2">Finished pictures are in your library, ready to choose when you add a product.</p>@endif

<div class="card"><div class="card-body">
  <h2 class="h5">Write a product description</h2>
  @if ($draft)
    <form method="POST" action="{{ route('app.studio.description.save') }}">@csrf<input type="hidden" name="product" value="{{ $draft['product'] }}">
      <label class="form-label" for="description">Draft for {{ $draft['name'] }}</label>
      <textarea class="form-control mb-2" id="description" name="description" rows="8" maxlength="5000">{{ $draft['text'] }}</textarea>
      <button class="btn btn-primary">Save to product</button></form>
    <hr>
  @endif
  @if ($products->isEmpty())<p class="mb-0">Add a product first.</p>@else
  <form method="POST" action="{{ route('app.studio.describe') }}">@csrf
    <label class="form-label" for="product">Product</label><select class="form-select mb-2" id="product" name="product">@foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
    <label class="form-label" for="notes">Anything to mention?</label><input class="form-control mb-2" id="notes" name="notes" maxlength="1000">
    <button class="btn btn-outline-primary">Write draft</button></form>
  @endif
</div></div>
@endsection
@push('scripts')
@include('app.studio.picker')
<script src="{{ asset('js/studio.js') }}?v=1"></script>
@endpush
