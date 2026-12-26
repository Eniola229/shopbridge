@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Tracking and analytics')
@section('content')
@php $tracking = \App\Services\Tracking\Tracking::class; @endphp
<div class="card"><div class="card-body">
  <p class="text-body-secondary">IDs and keys are set in <code>.env</code>. Nothing loads until a visitor accepts cookies.</p>
  <div class="d-flex flex-wrap gap-3 mb-3">
    @foreach ($services as $key => $label)
      <div class="border rounded p-3">
        <strong class="d-block">{{ $label }}</strong>
        <span class="badge {{ $tracking::configured($key) ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $tracking::configured($key) ? 'Configured' : 'Not configured' }}</span>
        @if ($key === 'google_ads')<span class="d-block small text-body-secondary mt-1">Browser only</span>
        @elseif ($tracking::serverReady($key))<form method="POST" action="{{ route('admin.tracking.test', $key) }}" class="mt-2">@csrf<button class="btn btn-sm btn-outline-primary">Send test event</button></form>
        @elseif ($tracking::configured($key))<span class="d-block small text-body-secondary mt-1">Server key missing</span>@endif
      </div>
    @endforeach
  </div>
  <form method="POST" action="{{ route('admin.tracking.update') }}">@csrf @method('PUT')
    <div class="table-responsive"><table class="table align-middle">
      <thead><tr><th>Event</th>@foreach ($services as $key => $label)<th class="text-center">{{ $label }}</th>@endforeach</tr></thead>
      <tbody>
        <tr><th>Service on</th>@foreach ($services as $key => $label)<td class="text-center"><input type="checkbox" class="form-check-input" name="on[{{ $key }}]" value="1" aria-label="{{ $label }} on" @checked($switches[$key]['on'] ?? true)></td>@endforeach</tr>
        @foreach ($events as $event => $map)
          <tr><td>{{ $map['label'] }}</td>@foreach ($services as $key => $label)<td class="text-center"><input type="checkbox" class="form-check-input" name="events[{{ $key }}][{{ $event }}]" value="1" aria-label="{{ $map['label'] }} to {{ $label }}" @checked($switches[$key]['events'][$event] ?? true)></td>@endforeach</tr>
        @endforeach
      </tbody>
    </table></div>
    <button class="btn btn-primary">Save</button>
  </form>
</div></div>
<div class="card"><div class="card-body"><h2 class="h6">Server delivery log (last 50)</h2>
  <div class="table-responsive"><table class="table"><thead><tr><th>When</th><th>Event</th><th>Service</th><th>Status</th><th>Tries</th><th>Error</th></tr></thead><tbody>
  @forelse ($log as $row)<tr><td>{{ \Illuminate\Support\Carbon::parse($row->created_at)->diffForHumans() }}</td><td>{{ $row->name }}</td><td>{{ $services[$row->service] ?? $row->service }}</td><td>{{ $row->status }}</td><td>{{ $row->attempts }}</td><td class="text-break">{{ $row->error }}</td></tr>
  @empty<tr><td colspan="6">Nothing sent yet.</td></tr>@endforelse
  </tbody></table></div>
</div></div>
@endsection
