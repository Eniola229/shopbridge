@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Set up by chat')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
  @php $total = count($steps) - 2; $n = count(array_diff($done, ['welcome', 'finish'])); @endphp
  <div class="small mb-1">Setup progress: {{ $n }} of {{ $total }}</div>
  <div class="progress mb-2" role="progressbar" aria-label="Setup progress" aria-valuenow="{{ $n }}" aria-valuemin="0" aria-valuemax="{{ $total }}"><div class="progress-bar" style="width:{{ min(100, round($n / max(1, $total) * 100)) }}%"></div></div>
  <p class="small text-body-secondary">Tell the assistant about your business, products and policies. It suggests changes and saves nothing until you confirm. Do not type passwords or payment keys here: connect those on the <a href="{{ route('app.connections.index') }}">Accounts</a> and <a href="{{ route('app.channels.index') }}">Channels</a> screens, and add your logo in <a href="{{ route('app.setup', 'branding') }}">branding</a>.</p>
</div></div>

<div class="card"><div class="card-body">
  @forelse ($chat['messages'] as $m)
    <div class="mb-2 {{ $m['from'] === 'you' ? 'text-end' : '' }}"><span class="d-inline-block rounded p-2 text-start {{ $m['from'] === 'you' ? 'bg-primary-subtle' : 'bg-body-secondary' }}" style="max-width:85%;white-space:pre-line">{{ $m['text'] }}</span></div>
  @empty
    <p>Start with something like: "We sell handmade soap in London. A lavender bar is 6 pounds and we have 40."</p>
  @endforelse
  <form method="POST" action="{{ route('app.setup-chat.say') }}" class="mt-3">@csrf
    <label class="form-label" for="message">Your message</label>
    <textarea class="form-control mb-2" id="message" name="message" rows="3" maxlength="4000" required>{{ old('message') }}</textarea>
    <button class="btn btn-primary">Send</button>
  </form>
  @if ($chat['messages'])<form method="POST" action="{{ route('app.setup-chat.clear') }}" class="mt-2">@csrf<button class="btn btn-sm btn-link p-0">Start again</button></form>@endif
</div></div>

@if ($chat['fields'] || $chat['products'])
<div class="card"><div class="card-body">
  <h2 class="h5">Check before saving</h2>
  <form method="POST" action="{{ route('app.setup-chat.apply') }}">@csrf
    @foreach ($chat['fields'] as $f => $value)
      <label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="fields[]" value="{{ $f }}" checked>
        <span class="form-check-label"><strong>{{ $fields[$f][0] }}</strong>@if ($business->$f) (replaces what is saved)@endif<span class="d-block small" style="white-space:pre-line">{{ $value }}</span></span></label>
    @endforeach
    @foreach ($chat['products'] as $k => $p)
      <label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="products[]" value="{{ $k }}" checked>
        <span class="form-check-label"><strong>New product: {{ $p['name'] }}</strong>, {{ $business->currency }} {{ number_format($p['price_minor'] / 100, 2) }}, stock {{ $p['stock'] ?? 'not tracked' }}
          @foreach ($p['options'] as $o)<span class="d-block small">Option {{ $o['name'] }}: {{ $o['price_minor'] === null ? 'same price' : $business->currency.' '.number_format($o['price_minor'] / 100, 2) }}, stock {{ $o['stock'] ?? 'shared' }}</span>@endforeach
          <span class="d-block small text-body-secondary">{{ $p['description'] }}</span></span></label>
    @endforeach
    <button class="btn btn-primary mt-2">Confirm and save ticked</button>
  </form>
</div></div>
@endif
@endsection
