@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Customers')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
@if (auth('web')->user()->businessRole() !== 'viewer')
<form method="POST" action="{{ route('app.customers.store') }}" class="row g-2 mb-3">@csrf
  @foreach (['name' => 'Name', 'email' => 'Email', 'phone' => 'Phone', 'country' => 'Country code, for example NG', 'tags' => 'Tags', 'notes' => 'Notes'] as $f => $l)<div class="col-md-4"><input class="form-control" name="{{ $f }}" value="{{ old($f) }}" placeholder="{{ $l }}" aria-label="{{ $l }}" @required($f === 'name')></div>@endforeach
  <div><button class="btn btn-primary">Add customer</button></div></form>
@endif
<form method="GET" class="d-flex gap-2 mb-3"><select class="form-select w-auto" name="segment" aria-label="Segment">@foreach (\App\Services\Growth\Segments::NAMES as $k => $n)<option value="{{ $k }}" @selected(request('segment') === $k)>{{ $n }}</option>@endforeach</select><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Search name, email, phone or tag" aria-label="Search"><button class="btn btn-outline-primary">Search</button>
  @if (auth('web')->user()->canManageProducts())<a class="btn btn-outline-secondary text-nowrap" href="{{ route('app.customers.export', request()->query()) }}">Export CSV</a>@endif</form>
<div class="table-responsive"><table class="table"><thead><tr><th>Name</th><th>Contact</th><th>Tags</th><th>Orders</th></tr></thead><tbody>
@forelse ($customers as $c)<tr><td><a href="{{ route('app.customers.show', $c) }}">{{ $c->name }}</a></td><td>{{ $c->email ?: $c->phone }}</td><td>{{ $c->tags }}</td><td>{{ $c->orders_count }}</td></tr>
@empty<tr><td colspan="4">No customers found.</td></tr>@endforelse
</tbody></table></div>{{ $customers->links() }}
</div></div>
@endsection
