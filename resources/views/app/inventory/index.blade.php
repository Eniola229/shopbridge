@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Inventory')
@section('content')
@php $manage = auth('web')->user()->canManageProducts(); @endphp
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
  <form method="GET" class="d-flex gap-2 flex-wrap mb-3">
    <input class="form-control w-auto" type="search" name="q" value="{{ request('q') }}" placeholder="Name or SKU" aria-label="Name or SKU">
    <label class="form-check align-self-center"><input class="form-check-input" type="checkbox" name="low" value="1" @checked(request('low'))><span class="form-check-label">Low stock only</span></label>
    <button class="btn btn-outline-primary">Search</button>
  </form>
  @forelse ($products as $p)
    <div class="border rounded-4 p-3 mb-3">
      <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
        <div><strong>{{ $p->name }}</strong>@if ($p->isLow()) <span class="badge text-bg-warning">Low stock</span>@endif
          <div class="small text-body-secondary">{{ $p->stock === null ? 'Stock not tracked' : $p->stock.' in stock' }}@foreach ($p->variants ?? [] as $v)@if ($v['stock'] !== null) &middot; {{ $v['name'] }}: {{ $v['stock'] }}@endif @endforeach</div></div>
        <a class="small" href="{{ route('app.inventory.index', ['product' => $p->id]) }}#history">History</a>
      </div>
      @if ($manage && ($p->stock !== null || collect($p->variants ?? [])->contains(fn ($v) => $v['stock'] !== null)))
      <form method="POST" action="{{ route('app.inventory.adjust', $p) }}" class="row g-2">@csrf
        @if ($p->variants)<div class="col-md-3"><select class="form-select" name="variant" aria-label="Option">@foreach ($p->variants as $v)<option value="{{ \App\Services\InventoryService::key($v) }}">{{ $v['name'] }}</option>@endforeach</select></div>@endif
        @if ($places->count() > 1)<div class="col-md-3"><select class="form-select" name="location_id" aria-label="Location">@foreach ($places as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></div>@endif
        <div class="col-md-2"><input class="form-control" type="number" name="change" placeholder="+10 or -2" aria-label="Change" required></div>
        <div class="col-md-3"><select class="form-select" name="reason" aria-label="Reason">@foreach (\App\Http\Controllers\App\InventoryController::REASONS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-2"><input class="form-control" name="note" maxlength="190" placeholder="Note" aria-label="Note"></div>
        <div class="col-md-2 d-grid"><button class="btn btn-outline-primary">Update</button></div>
      </form>
      @endif
    </div>
  @empty
    <x-empty title="No products found" text="Products you add show here with their stock." />
  @endforelse
  {{ $products->links() }}
</div></div>
<div class="card" id="history"><div class="card-body">
  <div class="d-flex justify-content-between mb-2"><h2 class="h5 mb-0">Stock history (latest 50)</h2>@if ($manage)<a class="btn btn-sm btn-outline-secondary" href="{{ route('app.inventory.export', request()->only('product')) }}">Export CSV</a>@endif</div>
  <div class="table-responsive"><table class="table"><thead><tr><th>Date</th><th>Product</th><th>Change</th><th>Left</th><th>Reason</th><th>By</th></tr></thead><tbody>
  @forelse ($movements as $m)<tr><td>{{ $m->created_at }}</td><td>{{ $m->product }}{{ $m->variant ? ', '.$m->variant : '' }}</td><td>{{ $m->change > 0 ? '+' : '' }}{{ $m->change }}</td><td>{{ $m->stock_after }}</td><td>{{ ucfirst(str_replace('_', ' ', $m->reason)) }}{{ $m->note ? ': '.$m->note : '' }}{{ $m->location ? ' ('.$m->location.')' : '' }}</td><td>{{ $m->actor }}</td></tr>
  @empty<tr><td colspan="6">No stock changes yet.</td></tr>@endforelse
  </tbody></table></div>
</div></div>
@endsection
