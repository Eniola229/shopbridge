@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Affiliates')
@section('content')
@if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
@if (session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
<p>Create a discount code first, then give it to an affiliate. Customers can type it in chat or on the order page.</p>
<form method="POST" action="{{ route('app.affiliates.store') }}" class="row g-2 mb-3">@csrf
  <div class="col-md-4"><input class="form-control" name="name" placeholder="Name" aria-label="Name" required></div>
  <div class="col-md-3"><select class="form-select" name="code" aria-label="Discount code" required>@foreach ($codes as $c)<option>{{ $c }}</option>@endforeach</select></div>
  <div class="col-md-3"><input class="form-control" type="number" name="percent" min="1" max="90" placeholder="Commission %" aria-label="Commission percent" required></div>
  <div class="col-md-2"><button class="btn btn-primary">Add</button></div>
</form>
<div class="table-responsive"><table class="table"><thead><tr><th>Name</th><th>Code</th><th>Orders</th><th>Sales</th><th>Owed</th><th>Record payout</th></tr></thead><tbody>
@forelse ($affiliates as $a)<tr><td>{{ $a->name }} ({{ $a->percent }}%)</td><td>{{ $a->code }}</td><td>{{ $a->orders }}</td><td>{{ $currency }} {{ number_format($a->sales / 100, 2) }}</td><td>{{ $currency }} {{ number_format($a->owed / 100, 2) }}</td><td>
  <form method="POST" action="{{ route('app.affiliates.paid', $a->id) }}" class="d-flex gap-1">@csrf<input class="form-control" type="number" step="0.01" min="0.01" name="amount" aria-label="Amount paid" required><button class="btn btn-outline-primary btn-sm">Save</button></form></td></tr>
@empty<tr><td colspan="6">No affiliates yet.</td></tr>@endforelse
</tbody></table></div>
</div></div>
@endsection
