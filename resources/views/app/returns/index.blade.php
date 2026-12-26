@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Returns')
@section('content')
@if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
<div class="card"><div class="card-body">
<p>Customer tracking page: <a href="{{ route('track.show', $businessId) }}">{{ route('track.show', $businessId) }}</a></p>
<div class="table-responsive"><table class="table"><thead><tr><th>Order</th><th>Type</th><th>Reason</th><th>Status</th></tr></thead><tbody>
@forelse ($returns as $r)<tr><td>{{ $r->reference }}</td><td>{{ ucfirst($r->type) }}</td><td>{{ $r->reason }}</td><td>
  @if ($r->status === 'open' && auth('web')->user()->businessRole() !== 'viewer')
    <form method="POST" action="{{ route('app.returns.decide', $r->id) }}">@csrf
      <input class="form-control mb-2" name="reply" maxlength="1000" placeholder="Note to customer" aria-label="Note to customer">
      <button class="btn btn-primary btn-sm" name="status" value="approved">Approve</button>
      <button class="btn btn-outline-secondary btn-sm" name="status" value="declined">Decline</button>
    </form>
  @else {{ ucfirst($r->status) }} @endif
</td></tr>
@empty<tr><td colspan="4">No requests yet.</td></tr>@endforelse
</tbody></table></div>{{ $returns->links() }}
</div></div>
@endsection
