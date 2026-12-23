@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Audit log')
@section('content')
<x-stats :items="$stats" />
<div class="card"><div class="card-body">
  <form class="row g-2 mb-3" method="GET">
    <div class="col-12 col-md-4"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Search action, person or note" aria-label="Search"></div>
    <div class="col-6 col-md-2"><select class="form-select" name="actor_type" aria-label="Who"><option value="">Anyone</option>@foreach (['admin','user','system'] as $t)<option @selected(request('actor_type')===$t)>{{ $t }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><input class="form-control" type="date" name="from" value="{{ request('from') }}" aria-label="From"></div>
    <div class="col-6 col-md-2"><input class="form-control" type="date" name="to" value="{{ request('to') }}" aria-label="To"></div>
    <div class="col-6 col-md-2 d-flex gap-2"><button class="btn btn-primary flex-fill" type="submit">Filter</button>
      @can('reports.export')<a class="btn btn-outline-secondary" href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}">CSV</a>@endcan</div>
  </form>
  @forelse ($logs as $l)
    @if ($loop->first)<div class="table-responsive"><table class="table table-hover"><thead><tr><th>When (UTC)</th><th>Who</th><th>Action</th><th>On</th><th>Note and changes</th><th>IP</th></tr></thead><tbody>@endif
    <tr><td class="text-nowrap">{{ $l->created_at->format('j M Y H:i:s') }}</td><td>{{ $l->actor_label }}</td><td><code>{{ $l->action }}</code></td><td>{{ $l->subject_type }} {{ $l->subject_label }}</td>
      <td>{{ $l->note }}@if ($l->before || $l->after)<div class="small text-body-secondary">{{ json_encode($l->before) }} &rarr; {{ json_encode($l->after) }}</div>@endif</td><td>{{ $l->ip }}</td></tr>
    @if ($loop->last)</tbody></table></div>@endif
  @empty<x-empty title="Nothing logged yet" text="Admin actions and sensitive customer actions appear here." />@endforelse
  {{ $logs->links() }}
</div></div>
@endsection
