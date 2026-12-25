@extends('layouts.dashboard', ['area' => 'app'])
@section('title', $bundle->exists ? 'Edit bundle' : 'New bundle')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
<form method="POST" action="{{ $bundle->exists ? route('app.bundles.update', $bundle) : route('app.bundles.store') }}">@csrf @if ($bundle->exists) @method('PUT') @endif
  <div class="row g-2 mb-3">
    <div class="col-md-6"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" required maxlength="190" value="{{ old('name', $bundle->name) }}"></div>
    <div class="col-md-3"><label class="form-label" for="category">Category</label><input class="form-control" id="category" name="category" maxlength="80" value="{{ old('category', $bundle->category) }}"></div>
    <div class="col-md-3"><label class="form-label" for="price">Bundle price</label><input class="form-control" id="price" name="price" type="number" step="0.01" min="0" required value="{{ old('price', $bundle->exists ? $bundle->price_minor / 100 : '') }}"></div>
  </div>
  <label class="form-label" for="description">Description</label><textarea class="form-control mb-3" id="description" name="description">{{ old('description', $bundle->description) }}</textarea>
  <h2 class="h6">Photos</h2>
  @include('partials.photos', ['keys' => old('images', $bundle->images ?? []), 'purpose' => 'product'])
  <h2 class="h6 mt-3">Items inside</h2>
  @for ($i = 0; $i < max(6, $parts->count() + 2); $i++)
    @php $part = $parts->values()->get($i); $chosen = old("parts.$i.choice", $part ? $part->product_id.($part->variant_key ? '|'.$part->variant_key : '') : ''); @endphp
    <div class="row g-2 mb-2">
      <div class="col-8"><select class="form-select" name="parts[{{ $i }}][choice]" aria-label="Item"><option value="">Choose a product</option>
        @foreach ($products as $p)
          @forelse ($p->variants ?? [] as $v)
            @php $key = \App\Services\InventoryService::key($v); @endphp
            <option value="{{ $p->id }}|{{ $key }}" @selected($chosen === $p->id.'|'.$key)>{{ $p->name }}, {{ $v['name'] }}</option>
          @empty
            <option value="{{ $p->id }}" @selected($chosen === $p->id)>{{ $p->name }}</option>
          @endforelse
        @endforeach
      </select></div>
      <div class="col-4"><input class="form-control" type="number" min="1" name="parts[{{ $i }}][quantity]" value="{{ old("parts.$i.quantity", $part?->quantity) }}" placeholder="Qty" aria-label="Quantity"></div>
    </div>
  @endfor
  <label class="form-label mt-2" for="status">Status</label>
  <select class="form-select w-auto mb-3" id="status" name="status"><option value="draft" @selected(old('status', $bundle->status) === 'draft')>Draft</option><option value="active" @selected(old('status', $bundle->status) === 'active')>On sale</option></select>
  <button class="btn btn-primary">Save bundle</button>
</form>
</div></div>
@endsection
