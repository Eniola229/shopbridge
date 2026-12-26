@extends('layouts.dashboard', ['area' => 'app'])
@section('title', $product->exists ? 'Edit product' : 'Add a product')
@section('content')
@php
  $money = fn ($v) => $v === null ? '' : number_format($v / 100, 2, '.', '');
  $images = old('images', $product->images ?? []);
  $variants = old('variants', collect($product->variants ?? [])->map(fn ($v) => ['id' => $v['id'] ?? $v['name'], 'stock_was' => $v['stock'], 'name' => $v['name'], 'price' => $money($v['price_minor']), 'stock' => $v['stock']])->all());
  $base = rtrim((string) config('r2.public_url'), '/');
  $names = ['Basics', 'Photos', 'Price and stock', 'Options', 'Delivery', 'Review'];
@endphp
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

@if ($product->exists && $product->type === 'digital')<p><a class="btn btn-outline-primary" href="{{ route('app.files.index', $product) }}">Add or change download files</a></p>@endif

<ol class="pz-stepper" id="wz-progress" aria-label="Steps">
  @foreach ($names as $i => $n)<li><a href="#" data-go="{{ $i }}"><span class="dot">{{ $i + 1 }}</span><span>{{ $n }}</span></a></li>@endforeach
</ol>

<form id="wz" method="POST" action="{{ $product->exists ? route('app.products.update', $product) : route('app.products.store') }}" novalidate
      data-presign="{{ route('app.uploads.presign') }}" data-complete="{{ route('app.uploads.complete') }}">
  @csrf @if ($product->exists) @method('PUT') <input type="hidden" name="stock_was" value="{{ old('stock_was', $product->stock) }}"> @endif
  <div class="card"><div class="card-body">
    <section data-step>
      <h2 class="h5">What are you selling?</h2><p class="text-body-secondary">Start with the name. The rest helps customers find it.</p>
      <div class="row g-3">
        <div class="col-md-8"><label class="form-label" for="name">Product name</label><input class="form-control form-control-lg" id="name" name="name" maxlength="190" required value="{{ old('name', $product->name) }}"></div>
        <div class="col-md-4"><label class="form-label" for="category">Category</label><input class="form-control form-control-lg" id="category" name="category" maxlength="80" list="cats" value="{{ old('category', $product->category) }}"><datalist id="cats">@foreach ($categories as $c)<option value="{{ $c }}">@endforeach</datalist></div>
        <div class="col-12"><label class="form-label" for="description">Description</label><textarea class="form-control" id="description" name="description" rows="5" maxlength="5000">{{ old('description', $product->description) }}</textarea></div>
        <div class="col-md-4"><label class="form-label" for="sku">SKU (optional)</label><input class="form-control" id="sku" name="sku" maxlength="60" value="{{ old('sku', $product->sku) }}"><div class="form-text">Your own stock code.</div></div>
      </div>
    </section>

    <section data-step hidden>
      <h2 class="h5">Add photos</h2><p class="text-body-secondary">The first one is the main picture. JPG, PNG or WebP, up to {{ config('shopbridge.uploads.max_mb') }} MB each, 8 at most.</p>
      <input class="form-control mb-2" type="file" id="files" accept="image/jpeg,image/png,image/webp" multiple>
      <div class="small mb-2" id="upload-status" role="status"></div>
      <div class="d-flex flex-wrap gap-2" id="photos">
        @foreach ($images as $key)
          <figure class="m-0 text-center" data-photo><img src="{{ $base }}/{{ $key }}" alt="" class="rounded-3 border d-block mb-1" style="width:104px;height:104px;object-fit:cover"><input type="hidden" name="images[]" value="{{ $key }}"><button type="button" class="btn btn-sm btn-outline-danger" data-remove>Remove</button></figure>
        @endforeach
      </div>
    </section>

    <section data-step hidden>
      <h2 class="h5">Price and stock</h2>
      <div class="row g-3">
        <div class="col-md-3"><label class="form-label" for="price">Price ({{ $product->currency }})</label><input class="form-control form-control-lg" type="number" step="0.01" min="0" id="price" name="price" required value="{{ old('price', $money($product->price_minor)) }}"></div>
        <div class="col-md-3"><label class="form-label" for="compare_at">Old price (optional)</label><input class="form-control form-control-lg" type="number" step="0.01" min="0" id="compare_at" name="compare_at" value="{{ old('compare_at', $money($product->compare_at_minor)) }}"><div class="form-text">Shown crossed out.</div></div>
        <div class="col-md-3"><label class="form-label" for="stock">Stock</label><input class="form-control form-control-lg" type="number" min="0" step="1" id="stock" name="stock" placeholder="Not tracked" value="{{ old('stock', $product->stock) }}"></div>
        <div class="col-md-3"><label class="form-label" for="low_stock">Low stock warning at</label><input class="form-control form-control-lg" type="number" min="0" step="1" id="low_stock" name="low_stock" value="{{ old('low_stock', $product->low_stock) }}"></div>
      </div>
    </section>

    <section data-step hidden>
      <h2 class="h5">Options</h2><p class="text-body-secondary">Sizes, colours and so on. Skip this step if there is only one kind. Leave an option's price empty to use the main price.</p>
      <div id="variants">
        @foreach ($variants as $i => $v)
          <div class="row g-2 mb-2" data-variant>
            <input type="hidden" name="variants[{{ $i }}][id]" value="{{ $v['id'] ?? '' }}"><input type="hidden" name="variants[{{ $i }}][stock_was]" value="{{ $v['stock_was'] ?? '' }}">
            <div class="col-md-5"><input class="form-control" name="variants[{{ $i }}][name]" value="{{ $v['name'] ?? '' }}" placeholder="Option name, for example Large / Red" aria-label="Option name" required></div>
            <div class="col-5 col-md-3"><input class="form-control" type="number" step="0.01" min="0" name="variants[{{ $i }}][price]" value="{{ $v['price'] ?? '' }}" placeholder="Price" aria-label="Option price"></div>
            <div class="col-4 col-md-2"><input class="form-control" type="number" min="0" name="variants[{{ $i }}][stock]" value="{{ $v['stock'] ?? '' }}" placeholder="Stock" aria-label="Option stock"></div>
            <div class="col-3 col-md-2 d-grid"><button type="button" class="btn btn-outline-danger" data-remove>Remove</button></div>
          </div>
        @endforeach
      </div>
      <button type="button" class="btn btn-outline-secondary btn-sm" id="add-variant"><x-icon name="plus" /> Add an option</button>
    </section>

    <section data-step hidden>
      <h2 class="h5">Delivery</h2>
      <label class="form-label" for="type">What kind of product is it?</label>
      <select class="form-select mb-3" id="type" name="type"><option value="physical" @selected(old('type', $product->type) !== 'digital')>Physical, it gets delivered</option><option value="digital" @selected(old('type', $product->type) === 'digital')>Digital, nothing to ship</option></select>
      <div class="row g-3" id="size">
        @foreach (['weight_grams' => 'Weight (grams)', 'length_cm' => 'Length (cm)', 'width_cm' => 'Width (cm)', 'height_cm' => 'Height (cm)'] as $f => $l)
        <div class="col-md-3"><label class="form-label" for="{{ $f }}">{{ $l }}</label><input class="form-control" type="number" min="0" step="1" id="{{ $f }}" name="{{ $f }}" value="{{ old($f, $product->{$f}) }}"></div>
        @endforeach
      </div>
    </section>

    <section data-step hidden>
      <h2 class="h5">Check and save</h2>
      <dl class="row" id="review"></dl>
      <div class="col-md-4"><label class="form-label" for="status">Show it to customers?</label>
        <select class="form-select" id="status" name="status">
          <option value="active" @selected(old('status', $product->status) === 'active')>Yes, put it on sale</option>
          <option value="draft" @selected(old('status', $product->status) === 'draft')>Not yet, keep as a draft</option>
        </select></div>
    </section>
  </div>
  <div class="card-footer d-flex justify-content-between">
    <button type="button" class="btn btn-outline-secondary" id="back">Back</button>
    <span>
      <button type="submit" class="btn btn-outline-secondary" id="draft" name="status" value="draft" formnovalidate>Save draft</button>
      <button type="button" class="btn btn-primary" id="next">Next <x-icon name="arrow-right" /></button>
      <button type="submit" class="btn btn-primary" id="save" hidden><x-icon name="check" /> Save product</button>
    </span>
  </div></div>
</form>
@endsection
@push('scripts')
<script src="{{ asset('js/uploader.js') }}" defer></script>
<script src="{{ asset('js/product-wizard.js') }}" defer></script>
@endpush
