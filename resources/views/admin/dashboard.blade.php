@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Overview')
@section('content')
<x-stats :items="$stats" />
<div class="card"><div class="card-header"><h2 class="h5 mb-0">Newest users</h2></div><div class="card-body">
@if ($recent->isEmpty())<x-empty title="No users yet" text="New sign-ups appear here." />
@else<div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Name</th><th>Email</th><th>Joined</th></tr></thead><tbody>
@foreach ($recent as $u)<tr><td>{{ $u->name }}</td><td>{{ $u->email }}</td><td>{{ $u->created_at->diffForHumans() }}</td></tr>@endforeach
</tbody></table></div>@endif
</div></div>
@endsection
