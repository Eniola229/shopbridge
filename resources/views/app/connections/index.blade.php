@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Payments and shipping accounts')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<p>Connect your own accounts. Money your customers pay goes straight to you. Keys are stored encrypted and never shown again.</p>
@foreach ($providers as $key => $name)
  @php $c = $connections->get($key); $shipping = isset(\App\Services\Shipping\Carriers::NAMES[$key]); @endphp
  @if ($loop->first || $shipping !== isset(\App\Services\Shipping\Carriers::NAMES[array_keys($providers)[$loop->index - 1]]))<h2 class="h5 mt-4">{{ $shipping ? 'Shipping' : 'Payments' }}</h2>@endif
  <div class="card mb-3"><div class="card-body">
    <h3 class="h6">{{ $name }} @if ($c)<span class="badge text-bg-success">Connected</span>@endif</h3>
    <form method="POST" action="{{ route('app.connections.save', $key) }}" class="row g-2">@csrf
      <div class="col-md-6"><input class="form-control" type="password" name="secret" autocomplete="off" placeholder="{{ $c ? 'Secret key saved (leave blank to keep)' : 'Secret key from your '.$name.' dashboard' }}" aria-label="{{ $name }} secret key"></div>
      @if (! $shipping)<div class="col-md-6"><input class="form-control" type="password" name="webhook_secret" autocomplete="off" placeholder="{{ $key === 'flutterwave' ? 'Secret hash' : 'Webhook signing secret' }}" aria-label="{{ $name }} webhook secret"></div>@endif
      @if ($key === 'shipbubble')<div class="col-md-6"><input class="form-control" name="meta[category_id]" value="{{ $c?->meta['category_id'] ?? '' }}" placeholder="Package category ID" aria-label="Package category ID"></div>@endif
      @if ($key === 'easyship')<div class="col-md-6"><input class="form-control" name="meta[category]" value="{{ $c?->meta['category'] ?? '' }}" placeholder="Item category (needed for labels)" aria-label="Item category"></div>@endif
      <div class="col-12"><button class="btn btn-primary btn-sm">Save</button></div>
    </form>
    @if ($c)
      @if (! $shipping)<p class="small mt-2 mb-1">Add this webhook address in {{ $name }}: <code class="text-break">{{ url('/webhooks/'.$key.'/'.$c->id) }}</code></p>@endif
      <div class="d-flex gap-2"><form method="POST" action="{{ route('app.connections.test', $key) }}">@csrf<button class="btn btn-sm btn-outline-primary">Test connection</button></form>
      <form method="POST" action="{{ route('app.connections.destroy', $key) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Disconnect</button></form></div>
    @endif
  </div></div>
@endforeach
@endsection
