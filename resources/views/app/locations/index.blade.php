@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Locations')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@unless ($enabled)<div class="alert alert-warning">Your plan does not include multiple locations. <a href="{{ route('app.billing.plans') }}">Upgrade your plan</a>. Stock already held elsewhere can still be moved back.</div>@endunless
<div class="card"><div class="card-body">
  <h2 class="h5">Your locations</h2>
  <p class="small text-body-secondary">Shops, warehouses or branches that hold stock. The main location holds everything not placed elsewhere, so stock you add on a product goes there.</p>
  @foreach ($places as $l)
    <details class="border rounded-4 p-3 mb-2"><summary><strong>{{ $l->name }}</strong>@if ($l->is_main) <span class="badge text-bg-primary">Main</span>@endif @unless ($l->active)<span class="badge text-bg-secondary">Paused</span>@endunless <span class="small text-body-secondary">{{ implode(', ', array_filter([$l->city, $l->country])) }}</span></summary>
    @if ($manage)
      <form method="POST" action="{{ route('app.locations.update', $l->id) }}" class="row g-2 mt-1">@csrf @method('PUT')
        <div class="col-md-3"><input class="form-control" name="name" value="{{ $l->name }}" maxlength="80" aria-label="Name" required></div>
        <div class="col-md-3"><input class="form-control" name="address" value="{{ $l->address }}" maxlength="250" placeholder="Address" aria-label="Address"></div>
        <div class="col-md-2"><input class="form-control" name="city" value="{{ $l->city }}" maxlength="80" placeholder="City" aria-label="City"></div>
        <div class="col-md-2"><input class="form-control" name="country" value="{{ $l->country }}" maxlength="2" placeholder="Country (NG)" aria-label="Country code"></div>
        @unless ($l->is_main)<label class="form-check col-md-1 align-self-center"><input class="form-check-input" type="checkbox" name="active" value="1" @checked($l->active)><span class="form-check-label">Active</span></label>@endunless
        <div class="col-md-1 d-grid"><button class="btn btn-outline-primary">Save</button></div>
      </form>
      @unless ($l->is_main)<form method="POST" action="{{ route('app.locations.destroy', $l->id) }}" class="mt-2" onsubmit="return confirm('Remove this location? Its stock moves to the main location.')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Remove</button></form>@endunless
    @endif
    </details>
  @endforeach
  @if ($manage && $enabled)
    <form method="POST" action="{{ route('app.locations.store') }}" class="row g-2 mt-2">@csrf
      <div class="col-md-3"><input class="form-control" name="name" maxlength="80" placeholder="New location name" aria-label="New location name" required></div>
      <div class="col-md-3"><input class="form-control" name="address" maxlength="250" placeholder="Address" aria-label="Address"></div>
      <div class="col-md-2"><input class="form-control" name="city" maxlength="80" placeholder="City" aria-label="City"></div>
      <div class="col-md-2"><input class="form-control" name="country" maxlength="2" placeholder="Country (NG)" aria-label="Country code"></div>
      <div class="col-md-2 d-grid"><button class="btn btn-primary">Add location</button></div>
    </form>
  @endif
</div></div>
<div class="card"><div class="card-body">
  <h2 class="h5">Stock by location</h2>
  <form method="GET" class="d-flex gap-2 mb-3"><input class="form-control w-auto" type="search" name="q" value="{{ request('q') }}" placeholder="Product name" aria-label="Product name"><button class="btn btn-outline-primary">Search</button></form>
  @forelse ($products as $p)
    @php
      $rows = [];
      if ($p->stock !== null) { $rows[''] = $p->variants ? 'Shared stock' : 'In stock'; }
      foreach ($p->variants ?? [] as $v) { if ($v['stock'] !== null) { $rows[\App\Services\InventoryService::key($v)] = $v['name']; } }
    @endphp
    <div class="border rounded-4 p-3 mb-3"><strong>{{ $p->name }}</strong>
      @forelse ($rows as $key => $label)
        <div class="small mt-1">{{ $label }}: @foreach ($locations->breakdown($p, (string) $key, $places) as $name => $n){{ $name }} {{ $n }}{{ $loop->last ? '' : ' · ' }}@endforeach</div>
        @if ($manage && $places->count() > 1)
          <form method="POST" action="{{ route('app.locations.transfer', $p) }}" class="row g-2 mt-1">@csrf <input type="hidden" name="variant" value="{{ $key }}">
            <div class="col-md-2"><input class="form-control form-control-sm" type="number" min="1" name="quantity" placeholder="Qty" aria-label="Quantity" required></div>
            <div class="col-md-4"><select class="form-select form-select-sm" name="from" aria-label="From">@foreach ($places as $l)<option value="{{ $l->id }}">From {{ $l->name }}</option>@endforeach</select></div>
            <div class="col-md-4"><select class="form-select form-select-sm" name="to" aria-label="To">@foreach ($places as $l)<option value="{{ $l->id }}" @selected($loop->index === 1)>To {{ $l->name }}</option>@endforeach</select></div>
            <div class="col-md-2 d-grid"><button class="btn btn-sm btn-outline-primary">Move</button></div>
          </form>
        @endif
      @empty
        <div class="small text-body-secondary">Stock not tracked</div>
      @endforelse
    </div>
  @empty
    <x-empty title="No products found" text="Products you add show here with their stock." />
  @endforelse
  {{ $products->links() }}
</div></div>
@endsection
