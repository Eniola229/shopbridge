@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Products')
@section('content')
<div class="card"><div class="card-body">
  <div class="d-flex flex-wrap gap-2 justify-content-between mb-3">
    <form method="GET" class="d-flex gap-2"><input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="Search your products" aria-label="Search"><button class="btn btn-outline-secondary" type="submit">Search</button></form>
    <a class="btn btn-primary" href="{{ route('app.products.create') }}"><x-icon name="plus" /> Add a product</a>
  </div>
  @forelse ($products as $p)
    <div class="border rounded-4 mb-3 d-flex flex-wrap align-items-center gap-3 p-3">
      @if ($p->imageUrl())<img src="{{ $p->imageUrl() }}" alt="" class="rounded-3 border" style="width:72px;height:72px;object-fit:cover">
      @else<div class="rounded-3 border bg-body-tertiary d-flex align-items-center justify-content-center" style="width:72px;height:72px"><x-icon name="image" /></div>@endif
      <div class="flex-grow-1" style="min-width:180px;flex-basis:0">
        <div class="fw-semibold text-break">{{ $p->name }}</div>
        <div class="small text-body-secondary">{{ $p->category ?: 'No category' }} &middot; {{ $p->stock === null ? 'Stock not tracked' : $p->stock.' in stock' }} &middot; {{ count($p->variants ?? []) }} options</div>
      </div>
      <div class="fw-semibold text-nowrap">{{ $p->currency }} {{ number_format($p->price_minor / 100, 2) }}</div>
      <span class="badge rounded-pill {{ $p->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $p->status === 'active' ? 'On sale' : 'Draft' }}</span>
      <div class="d-flex gap-2">
        <a class="btn btn-sm btn-outline-primary" href="{{ route('app.products.edit', $p) }}">Edit</a>
        <form method="POST" action="{{ route('app.products.destroy', $p) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Delete '.$p->name.'?') }})">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Delete</button></form>
      </div>
    </div>
  @empty
    <x-empty :title="$total ? 'Nothing matches your search' : 'No products yet'" :text="$total ? 'Try another word.' : 'Add your first product. It takes a few short steps.'" />
  @endforelse
  {{ $products->links() }}
</div></div>
@endsection
