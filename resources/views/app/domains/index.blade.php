@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Custom domain')
@section('content')
@if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
@if (session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
@if (! $ready)
  <p>Custom domains are not set up yet. Contact support.</p>
@elseif (! $domain)
  <p>Show your store on a domain you own, for example shop.yourname.com.</p>
  <form method="POST" action="{{ route('app.domains.store') }}" class="d-flex gap-2">@csrf<input class="form-control" name="hostname" placeholder="shop.yourname.com" aria-label="Your domain" required><button class="btn btn-primary">Add domain</button></form>
@else
  <h2 class="h5">{{ $domain->hostname }}: {{ $domain->status === 'active' ? 'Live' : 'Waiting for DNS' }}</h2>
  <p>Add these records where you bought the domain:</p>
  <div class="table-responsive"><table class="table"><thead><tr><th>Type</th><th>Name</th><th>Value</th></tr></thead><tbody>
  @foreach (json_decode($domain->records, true) ?: [] as $r)<tr><td>{{ $r['type'] ?? '' }}</td><td><code>{{ $r['name'] ?? '' }}</code></td><td><code>{{ $r['value'] ?? '' }}</code></td></tr>@endforeach
  </tbody></table></div>
  @if ($domain->reason)<p class="text-body-secondary">{{ $domain->reason }}</p>@endif
  <div class="d-flex gap-2">
    <form method="POST" action="{{ route('app.domains.check') }}">@csrf<button class="btn btn-primary">Check DNS</button></form>
    <form method="POST" action="{{ route('app.domains.destroy') }}">@csrf @method('DELETE')<button class="btn btn-outline-danger">Remove</button></form>
  </div>
@endif
</div></div>
@endsection
