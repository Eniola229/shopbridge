@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Channels')
@section('content')
@php
  $guides = [
    'whatsapp' => ['Have a Facebook login that manages your business, and a phone number for WhatsApp.', 'Press Connect and follow the steps to choose the business and number.', 'You can start a reply only within 24 hours of the customer’s last message.'],
    'instagram' => ['Switch your Instagram account to a business or creator account.', 'In the Instagram app settings, allow connected tools to access messages.', 'Press Connect and sign in with that account.'],
    'messenger' => ['You need a Facebook Page where you have full control.', 'Press Connect, sign in and pick that Page.'],
    'x' => ['Press Connect and sign in with your business account.', 'Messages in encrypted X Chat may not arrive here.'],
  ];
  $connected = $connections->count();
@endphp
<p class="text-body-secondary">{{ $connected }} of {{ $limit ?? 'unlimited' }} channels connected on your plan.</p>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@unless ($storageReady)<div class="alert alert-warning">File storage is not set up, so pictures and files cannot be received or sent yet.</div>@endunless

@if ($connections->contains('status', 'reconnect'))
<div class="alert alert-warning" role="alert"><strong>Reconnect your channels.</strong> Messaging has moved to a new service. Press Connect again on each card below. Your past conversations are kept.</div>
@endif

<div class="row g-3">
@foreach (\App\Services\Channels\Channels::NAMES as $key => $name)
  @php
    $c = $connections[$key] ?? null;
    $ready = \App\Services\Channels\Channels::configured($key);
    $unavailable = ! $ready && ! $c;
    $plans = app(\App\Services\PlanLimits::class);
    $business = auth('web')->user()->business()->id;
    $locked = $plans->platformBlock($business, $key);
    $blocked = $c ? \App\Services\Channels\Channels::block($c) : $plans->connectBlock($business, $key);
  @endphp
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="d-flex justify-content-between align-items-start gap-2"><h2 class="h5">{{ $name }}</h2>
      <span class="badge {{ $locked ? 'text-bg-warning' : (! $c ? 'text-bg-secondary' : (in_array($c->status, ['error', 'reconnect']) ? 'text-bg-danger' : 'text-bg-success')) }}">{{ $unavailable ? 'Unavailable' : ($locked ? ($c ? 'Paused' : 'Locked') : (! $c ? 'Not connected' : ($c->status === 'reconnect' ? 'Reconnect needed' : ($c->status === 'error' ? 'Needs attention' : 'Connected')))) }}</span></div>

    @if ($key === 'x' && ! $unavailable)<p class="small text-body-secondary mb-2">X may not send messages from its encrypted X Chat to Shopbridge.</p>@endif

    @if ($blocked && ! $unavailable && $c?->status !== 'reconnect')
      <div class="alert alert-warning small mt-2">{{ $blocked }} @if ($c)Replies are switched off. Your history is kept and new messages are still received. @endif<a class="alert-link" href="{{ route('app.billing.plans') }}">Upgrade plan</a></div>
    @endif

    @if ($c)
      <p class="mb-1">{{ $c->name }}</p>
      <p class="small text-body-secondary mb-2">Last message received: {{ $c->last_inbound_at?->diffForHumans() ?? 'none yet' }}. Last reply delivered to the platform: {{ $c->last_outbound_at?->diffForHumans() ?? 'none yet' }}.</p>
      @if ($c->last_error)<div class="alert alert-danger small">{{ $c->last_error }}</div>@endif
      @unless ($blocked)
      <form method="POST" action="{{ route('app.channels.settings', $c->id) }}" class="mb-2">@csrf
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="auto-{{ $key }}" name="auto_reply" value="1" @checked($c->auto_reply) onchange="this.form.submit()">
          <label class="form-check-label" for="auto-{{ $key }}">Reply to customers automatically on this channel</label></div>
        <noscript><button class="btn btn-sm btn-outline-primary">Save</button></noscript>
      </form>
      @endunless
      <form method="POST" action="{{ route('app.channels.destroy', $c->id) }}" onsubmit="return confirm('Disconnect {{ $name }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Disconnect</button></form>
    @endif

    @if ($unavailable)
      <p class="small text-body-secondary mt-2 mb-0">Connecting is not set up yet. Contact support.</p>
    @elseif ($ready && ! $locked && (($c && in_array($c->status, ['error', 'reconnect'])) || (! $c && ! $blocked)))
      <form method="POST" action="{{ route('app.channels.start', $key) }}" class="mt-2">@csrf<button class="btn btn-primary">{{ $c ? 'Connect again' : 'Connect' }}</button></form>
    @endif

    @unless ($unavailable)
      <details class="mt-3"><summary>Setup guide</summary><ol class="small mt-2 mb-0">@foreach ($guides[$key] as $step)<li class="mb-1">{{ $step }}</li>@endforeach</ol></details>
    @endunless
  </div></div></div>
@endforeach
</div>
@endsection
