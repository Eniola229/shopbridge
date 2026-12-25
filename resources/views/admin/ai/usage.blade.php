@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'AI usage')
@section('content')
<p><a href="{{ route('admin.ai.index') }}">AI settings</a></p>
<div class="card"><div class="card-body">Spent today: <strong>USD {{ number_format($today / 1e6, 2) }}</strong> &middot; This month: <strong>USD {{ number_format($month / 1e6, 2) }}</strong>
  <div class="small text-body-secondary">Worked out from the prices you typed for each model. Check it against your providers' invoices.</div></div></div>
<div class="card"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Feature</th><th>Model</th><th>Calls</th><th>Errors</th><th>Tokens in / out</th><th>Units</th><th>Avg time</th><th>Cost (USD)</th></tr></thead><tbody>
@forelse ($byModel as $r)<tr><td>{{ $tasks[$r->task][0] ?? $r->task }}</td><td>{{ $r->model_name }}</td><td>{{ $r->calls }}</td><td>{{ $r->errors }}</td><td>{{ number_format($r->tin) }} / {{ number_format($r->tout) }}</td><td>{{ number_format($r->units) }}</td><td>{{ number_format($r->ms / 1000, 1) }} s</td><td>{{ number_format($r->cost / 1e6, 4) }}</td></tr>
@empty<tr><td colspan="8">No AI calls this month.</td></tr>@endforelse
</tbody></table></div></div>
<div class="card"><div class="card-header"><h2 class="h6 mb-0">Latest calls</h2></div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>When</th><th>Feature</th><th>Model</th><th>Instructions</th><th>Result</th><th>Cost (USD)</th></tr></thead><tbody>
@foreach ($recent as $r)<tr><td>{{ $r->created_at }}</td><td>{{ $tasks[$r->task][0] ?? $r->task }}</td><td>{{ $r->model_name }}</td><td>{{ $r->skill_version }}</td><td>{{ $r->ok ? 'OK' : $r->error }}</td><td>{{ number_format($r->cost_micros / 1e6, 4) }}</td></tr>@endforeach
</tbody></table></div></div>
@endsection
