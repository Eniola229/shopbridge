@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Businesses')
@section('content')
<p class="text-body-secondary">{{ $allowance['used'] }} {{ $allowance['limit'] === null ? '' : 'of '.$allowance['limit'] }} {{ Str::plural('business', $allowance['limit'] ?? $allowance['used']) }} you own.</p>
<div class="card"><div class="card-body">
  <div class="d-flex flex-wrap gap-2 justify-content-between mb-3">
    <form method="GET" class="d-flex gap-2"><input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="Search your businesses" aria-label="Search"><button class="btn btn-outline-secondary">Search</button></form>
    @if ($allowance['canAdd'])<a class="btn btn-primary ms-auto" href="{{ route('app.business.create') }}"><x-icon name="plus" /> Add a business</a>
    @else<a class="btn btn-outline-primary ms-auto" href="{{ route('app.billing.plans') }}">Upgrade to add more</a>@endif
  </div>
  @forelse ($businesses as $b)
    <div class="border rounded-4 mb-3 d-flex flex-wrap align-items-center gap-3 p-3">
      @if ($b->logo_key)<img src="{{ rtrim((string) config('r2.public_url'), '/').'/'.$b->logo_key }}" alt="" class="rounded-3 border" style="width:72px;height:72px;object-fit:cover">
      @else<div class="rounded-3 border bg-body-tertiary d-flex align-items-center justify-content-center" style="width:72px;height:72px"><x-icon name="store" /></div>@endif
      <div class="flex-grow-1" style="min-width:180px;flex-basis:0">
        <div class="fw-semibold text-break">{{ $b->name }}</div>
        <div class="small text-body-secondary">{{ $b->category ?: 'No category' }} &middot; {{ Str::headline($roles[$b->id]) }}</div>
      </div>
      @if ($b->id === $current)<span class="badge rounded-pill text-bg-success">Working here</span>
      @else<form method="POST" action="{{ route('app.team.switch') }}">@csrf<input type="hidden" name="business_id" value="{{ $b->id }}"><button class="btn btn-sm btn-outline-primary">Switch to</button></form>@endif
      @if ($roles[$b->id] === 'owner')<form method="POST" action="{{ route('app.business.open', $b->id) }}">@csrf<button class="btn btn-sm btn-outline-primary">Edit</button></form>@endif
    </div>
  @empty
    <x-empty title="Nothing matches your search" text="Try another word." />
  @endforelse
  {{ $businesses->links() }}
</div></div>
@endsection
