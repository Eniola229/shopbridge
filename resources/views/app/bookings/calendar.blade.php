@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Booking calendar')
@section('content')
<p class="d-flex gap-3"><a href="{{ route('app.bookings.calendar', ['month' => $month->subMonth()->format('Y-m')]) }}">Previous</a><strong>{{ $month->format('F Y') }}</strong><a href="{{ route('app.bookings.calendar', ['month' => $month->addMonth()->format('Y-m')]) }}">Next</a><a class="ms-auto" href="{{ route('app.bookings.index') }}">List</a></p>
<div class="card"><div class="card-body"><div style="overflow-x:auto"><table class="table table-bordered" style="table-layout:fixed;min-width:700px">
<thead><tr>@foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)<th>{{ $d }}</th>@endforeach</tr></thead><tbody>
@php $first = $month->startOfWeek(\Carbon\CarbonInterface::MONDAY); $weeks = (int) ceil(($month->dayOfWeekIso - 1 + $month->daysInMonth) / 7); @endphp
@for ($w = 0; $w < $weeks; $w++)<tr>
  @for ($d = 0; $d < 7; $d++)
    @php $day = $first->addDays($w * 7 + $d); @endphp
    <td style="height:90px;vertical-align:top"><div class="{{ $day->month === $month->month ? 'fw-semibold' : 'text-body-secondary' }}">{{ $day->day }}</div>
      @foreach ($byDay->get($day->format('Y-m-d'), []) as $b)<div class="small text-break">{{ $b->localStart()->format('H:i') }} {{ $b->item->name }} ({{ $b->quantity }})</div>@endforeach</td>
  @endfor
</tr>@endfor
</tbody></table></div></div></div>
@endsection
