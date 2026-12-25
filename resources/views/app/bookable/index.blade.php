@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Bookable items')
@section('content')
<p><a href="{{ route('app.bookings.index') }}">Bookings</a> &middot; <a href="{{ route('app.bookings.calendar') }}">Calendar</a></p>
<div class="card"><div class="card-body">
  @if (auth('web')->user()->canManageProducts())<div class="d-grid d-sm-flex justify-content-sm-end mb-3"><a class="btn btn-primary btn-lg" href="{{ route('app.bookable.create') }}">Add booking</a></div>@endif
  @forelse ($items as $i)
    <div class="border rounded-4 p-3 mb-2 d-flex flex-wrap gap-3 align-items-center">
      <div class="flex-grow-1"><div class="fw-semibold">{{ $i->name }}</div><div class="small text-body-secondary">{{ \App\Models\BookableItem::TYPES[$i->type] }} &middot; capacity {{ $i->capacity }} &middot; {{ $i->price_minor ? $i->currency.' '.number_format($i->price_minor / 100, 2) : 'Free' }}</div></div>
      <span class="badge {{ $i->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $i->status === 'active' ? 'Open' : 'Draft' }}</span>
      @if (auth('web')->user()->canManageProducts())
        <a class="btn btn-sm btn-outline-primary" href="{{ route('app.bookable.edit', $i) }}">Edit</a>
        <form method="POST" action="{{ route('app.bookable.destroy', $i) }}" onsubmit="return confirm('Delete this item?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>
      @endif
    </div>
  @empty
    <x-empty title="Nothing to book yet" text="Add rooms, seats, appointments or events." />
    @if (auth('web')->user()->canManageProducts())<div class="text-center mb-3"><a class="btn btn-primary" href="{{ route('app.bookable.create') }}">Add booking</a></div>@endif
  @endforelse
  {{ $items->links() }}
</div></div>
@endsection
