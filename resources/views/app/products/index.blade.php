@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Products')
@section('content')
<p><a href="{{ route('app.products.index', ['low' => 1]) }}">Low stock only</a> &middot; <a href="{{ route('app.products.index') }}">All</a> &middot; <a href="{{ route('app.products.export') }}">Export CSV</a></p>
<form method="POST" action="{{ route('app.products.import') }}" enctype="multipart/form-data" class="d-flex gap-2 mb-3">@csrf<input class="form-control w-auto" type="file" name="file" accept=".csv" required aria-label="CSV file with name, price, sku, category, stock"><button class="btn btn-outline-primary">Import CSV</button></form>
<div class="card"><div class="card-body">
  <div class="d-flex flex-wrap gap-2 justify-content-between mb-3">
    <form method="GET" class="d-flex gap-2"><input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="Search your products" aria-label="Search"><button class="btn btn-outline-secondary" type="submit">Search</button></form>
    @can('create', \App\Models\Product::class)<a class="btn btn-outline-primary ms-auto" href="{{ route('app.bundles.create') }}">Add a bundle</a><a class="btn btn-primary" href="{{ route('app.products.create') }}"><x-icon name="plus" /> Add a product</a>@endcan
  </div>
  @forelse ($products as $p)
    <div class="border rounded-4 mb-3 d-flex flex-wrap align-items-center gap-3 p-3">
      @if ($p->imageUrl())<img src="{{ $p->imageUrl() }}" alt="" class="rounded-3 border" style="width:72px;height:72px;object-fit:cover">
      @else<div class="rounded-3 border bg-body-tertiary d-flex align-items-center justify-content-center" style="width:72px;height:72px"><x-icon name="image" /></div>@endif
      <div class="flex-grow-1" style="min-width:180px;flex-basis:0">
        <div class="fw-semibold text-break">{{ $p->name }}</div>
        <div class="small text-body-secondary">{{ $p->category ?: 'No category' }} &middot; {{ ($n = $p->availableStock()) === null ? 'Stock not tracked' : $n.' in stock' }} &middot; {{ $p->type === 'bundle' ? 'Bundle' : count($p->variants ?? []).' options' }}</div>
        @if ($p->related->isNotEmpty())<div class="small text-body-secondary">Goes with: {{ $p->related->pluck('name')->join(', ') }}</div>@endif
      </div>
      <div class="fw-semibold text-nowrap">{{ $p->currency }} {{ number_format($p->price_minor / 100, 2) }}</div>
      <span class="badge rounded-pill {{ $p->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $p->status === 'active' ? 'On sale' : 'Draft' }}</span>
      @can('update', $p)<div class="d-flex gap-2">
        @if ($p->type === 'digital')<a class="btn btn-sm btn-outline-primary" href="{{ route('app.files.index', $p) }}">Files</a>@endif
        <a class="btn btn-sm btn-outline-primary" href="{{ route('app.related.edit', $p) }}">Related</a>
        <a class="btn btn-sm btn-outline-primary" href="{{ route('app.products.edit', $p) }}">Edit</a>
        <form method="POST" action="{{ route('app.products.destroy', $p) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Delete '.$p->name.'?') }})">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Delete</button></form>
      </div>@endcan
    </div>
  @empty
    <x-empty :title="$total ? 'Nothing matches your search' : 'No products yet'" :text="$total ? 'Try another word.' : 'Add your first product. It takes a few short steps.'" />
  @endforelse
  {{ $products->links() }}
</div></div>
@endsection
