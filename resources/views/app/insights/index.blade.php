@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Insights')
@section('content')
<div class="card"><div class="card-body">
<p>Based only on your paid orders from the last 60 days. Forecasts are rough estimates.</p>
<div class="table-responsive"><table class="table"><thead><tr><th>Product</th><th>Last 30 days</th><th>30 days before</th><th>Next 30 days (estimate)</th><th>Suggestion</th></tr></thead><tbody>
@forelse ($rows as $r)<tr><td>{{ $r->name }}</td><td>{{ $r->now }}</td><td>{{ $r->before }}</td><td>{{ $r->next }}</td><td>{{ $r->tip }}</td></tr>
@empty<tr><td colspan="5">Not enough sales yet.</td></tr>@endforelse
</tbody></table></div>
</div></div>
@endsection
