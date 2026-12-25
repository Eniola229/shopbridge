@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Plans')
@section('content')
<div class="card"><div class="card-body">
  <p class="text-end"><a class="btn btn-primary" href="{{ route('admin.plans.create') }}">Add a plan</a></p>
  @forelse ($plans as $p)
    <div class="d-flex flex-wrap gap-2 align-items-center border rounded-4 p-3 mb-2">
      <div class="flex-grow-1"><strong>{{ $p->name }}</strong> &middot; ${{ number_format($p->monthly_minor / 100, 2) }} a month</div>
      <span class="badge {{ $p->active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $p->active ? 'On' : 'Off' }}</span>
      <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.plans.edit', $p) }}">Edit</a>
      <form method="POST" action="{{ route('admin.plans.destroy', $p) }}" onsubmit="return confirm('Delete this plan?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>
    </div>
  @empty
    <p>No plans yet. Run the plan seeder or add one.</p>
  @endforelse
</div></div>
@endsection
