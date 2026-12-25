@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Overview')
@section('content')
<x-stats :items="$stats" />
<div class="btn-group btn-group-sm mb-3">@foreach ([3, 6, 12] as $m)<a class="btn {{ $months === $m ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('admin.dashboard', ['months' => $m]) }}">{{ $m }} months</a>@endforeach</div>
<div class="row">
@foreach ($charts as $title => $data)
  @php
    $labels = array_keys($data); $values = array_values($data); $n = count($values);
    $max = max(1, max($values));
    $cash = str_contains($title, 'USD');
    $format = fn ($v) => ($cash ? '$' : '').number_format($v, $cash ? 2 : 0);
    // Server-drawn SVG: no chart library, so nothing for the security policy to block.
    $points = [];
    foreach ($values as $i => $v) { $points[] = [round($i * 600 / max(1, $n - 1), 1), round(150 - $v / $max * 135, 1)]; }
    $line = 'M'.$points[0][0].','.$points[0][1];
    for ($i = 1; $i < $n; $i++) {
        [$x0, $y0] = $points[$i - 1]; [$x1, $y1] = $points[$i]; $mid = round(($x0 + $x1) / 2, 1);
        $line .= " C$mid,$y0 $mid,$y1 $x1,$y1";
    }
    $color = ['#6366f1', '#10b981', '#f59e0b', '#ec4899', '#06b6d4', '#8b5cf6', '#ef4444'][$loop->index % 7];
  @endphp
  <div class="col-lg-6 mb-3"><div class="card h-100"><div class="card-body">
    <div class="d-flex justify-content-between align-items-baseline mb-3">
      <h2 class="h6 mb-0">{{ $title }}</h2>
      <div class="text-end"><div class="h4 mb-0">{{ $format(array_sum($values)) }}</div><small class="text-body-secondary">last {{ $months }} months</small></div>
    </div>
    <div class="d-flex gap-2">
      <div class="d-flex flex-column justify-content-between text-end small text-body-secondary" style="height:160px"><span>{{ $format($max) }}</span><span>{{ $format(0) }}</span></div>
      <div class="flex-fill" style="min-width:0">
        <svg viewBox="0 0 600 160" preserveAspectRatio="none" width="100%" height="160" style="overflow:visible;display:block" role="img" aria-label="{{ $title }} by month">
          <defs><linearGradient id="fade{{ $loop->index }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{{ $color }}" stop-opacity=".22"/><stop offset="1" stop-color="{{ $color }}" stop-opacity="0"/></linearGradient></defs>
          @foreach ([15, 60, 105, 150] as $y)<line x1="0" x2="600" y1="{{ $y }}" y2="{{ $y }}" stroke="currentColor" stroke-opacity=".1" vector-effect="non-scaling-stroke"/>@endforeach
          <path d="{{ $line }} L600,150 L0,150 Z" fill="url(#fade{{ $loop->index }})"/>
          <path d="{{ $line }}" fill="none" stroke="{{ $color }}" stroke-width="2" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
          @foreach ($points as $i => [$x, $y])
            <g class="pt"><rect x="{{ $x - 300 / max(1, $n - 1) }}" y="0" width="{{ 600 / max(1, $n - 1) }}" height="160" fill="transparent"/>
              <path d="M{{ $x }},{{ $y }}h0" stroke="{{ $color }}" stroke-width="9" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
              <title>{{ $labels[$i] }}: {{ $format($values[$i]) }}</title></g>
          @endforeach
        </svg>
        <div class="d-flex justify-content-between small text-body-secondary mt-1"><span>{{ $labels[0] }}</span><span>{{ $labels[intdiv($n - 1, 2)] }}</span><span>{{ $labels[$n - 1] }}</span></div>
      </div>
    </div>
  </div></div></div>
@endforeach
</div>
<style>.pt path{opacity:0;transition:opacity .15s}.pt:hover path{opacity:1}</style>
<div class="card mb-3"><div class="card-body"><h2 class="h6">Orders by status</h2>
  @forelse ($orderStatuses as $status => $total)<span class="me-3">{{ ucfirst(str_replace('_', ' ', $status)) }}: <strong>{{ $total }}</strong></span>@empty<p class="mb-0">No orders yet.</p>@endforelse
</div></div>
<div class="card"><div class="card-header"><h2 class="h5 mb-0">Newest users</h2></div><div class="card-body">
@if ($recent->isEmpty())<x-empty title="No users yet" text="New sign-ups appear here." />
@else<div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Name</th><th>Email</th><th>Joined</th></tr></thead><tbody>
@foreach ($recent as $u)<tr><td>{{ $u->name }}</td><td>{{ $u->email }}</td><td>{{ $u->created_at->diffForHumans() }}</td></tr>@endforeach
</tbody></table></div>@endif
</div></div>
@endsection
