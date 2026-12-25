@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Channels')
@section('content')
@php
  $guides = [
    'whatsapp' => [
      'Create a Meta developer account at developers.facebook.com and an app of type Business, then add the WhatsApp product.',
      'Complete business verification in Meta Business settings. Meta requires it before real customers can be messaged.',
      'For testing, open WhatsApp, API Setup in your app. Copy the test phone number ID, the WhatsApp Business account ID and the access token into the form below, and add your own phone as a test recipient.',
      'For a live number, use a permanent system user token, or the Connect with Facebook button once Embedded Signup is set up and the app has passed review.',
    ],
    'instagram' => [
      'Switch your Instagram account to a business or creator account.',
      'In the Instagram app settings, allow connected tools to access messages.',
      'Press Connect and sign in with that account. Until Meta approves the app, the account must be added to it as a tester.',
    ],
    'messenger' => [
      'You need a Facebook Page where you have full control.',
      'Press Connect, sign in, and share that Page.',
      'Until Meta approves the app, only people with a role on the app can message the Page and be seen here.',
    ],
    'x' => [
      'Press Connect and sign in with your business account.',
      'Only unencrypted direct messages can be read. Conversations that X has moved to encrypted X Chat do not appear here.',
      'X charges the platform for each message read or sent, and allows 15 sends in 15 minutes.',
    ],
  ];
  $connected = $connections->count();
@endphp
<p class="text-body-secondary">{{ $connected }} of {{ $limit ?? 'unlimited' }} channels connected on your plan.</p>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@unless ($storageReady)<div class="alert alert-warning">File storage is not set up, so pictures and files cannot be received or sent yet.</div>@endunless

@if ($pages)
<div class="card mb-3"><div class="card-body"><h2 class="h6">Which Page should be connected?</h2>
  <form method="POST" action="{{ route('app.channels.page') }}" class="d-flex gap-2 flex-wrap">@csrf
    <select class="form-select w-auto" name="page_id" aria-label="Facebook Page">@foreach ($pages as $p)<option value="{{ $p['id'] }}">{{ $p['name'] }}</option>@endforeach</select>
    <button class="btn btn-primary">Connect this Page</button>
  </form>
</div></div>
@endif

<div class="row g-3">
@foreach (\App\Services\Channels\Channels::NAMES as $key => $name)
  @php
    $c = $connections[$key] ?? null;
    $ready = \App\Services\Channels\Channels::configured($key);
    $soon = ! $ready && ! $c;
  @endphp
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="d-flex justify-content-between align-items-start gap-2"><h2 class="h5">{{ $name }}</h2>
      <span class="badge {{ ! $c ? 'text-bg-secondary' : ($c->status === 'error' ? 'text-bg-danger' : 'text-bg-success') }}">{{ $soon ? 'Coming soon' : (! $c ? 'Not connected' : ($c->status === 'error' ? 'Needs attention' : 'Connected')) }}</span></div>

    @if ($c)
      <p class="mb-1">{{ $c->name }}</p>
      <p class="small text-body-secondary mb-2">Last message received: {{ $c->last_inbound_at?->diffForHumans() ?? 'none yet' }}. Last reply delivered to the platform: {{ $c->last_outbound_at?->diffForHumans() ?? 'none yet' }}.</p>
      @if ($c->last_error)<div class="alert alert-danger small">{{ $c->last_error }}</div>@endif
      @unless (\App\Services\Channels\Channels::withinLimit($c))<div class="alert alert-warning small">Your plan does not cover this channel, so replies are switched off.</div>@endunless
      <form method="POST" action="{{ route('app.channels.settings', $c->id) }}" class="mb-2">@csrf
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="auto-{{ $key }}" name="auto_reply" value="1" @checked($c->auto_reply) onchange="this.form.submit()">
          <label class="form-check-label" for="auto-{{ $key }}">Answer photo and link availability questions automatically</label></div>
        <noscript><button class="btn btn-sm btn-outline-primary">Save</button></noscript>
      </form>
      <form method="POST" action="{{ route('app.channels.destroy', $c->id) }}" onsubmit="return confirm('Disconnect {{ $name }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Disconnect</button></form>
    @endif

    @if ($soon)
      <p class="small text-body-secondary mt-2 mb-0">This feature is coming soon.</p>
    @elseif ($ready && (! $c || $c->status === 'error'))
      @if ($key === 'whatsapp')
        @if ($signup)
          <div class="mt-2" id="wa-signup" data-app="{{ config('channels.meta.app_id') }}" data-config="{{ config('channels.meta.whatsapp_config_id') }}" data-version="{{ config('channels.meta.version') }}">
            <label class="form-label small" for="wa-pin">Choose a 6-digit PIN for the number (or enter its existing one)</label>
            <div class="d-flex gap-2"><input class="form-control w-auto" id="wa-pin" inputmode="numeric" maxlength="6" autocomplete="off"><button type="button" class="btn btn-primary" id="wa-start" disabled>Connect with Facebook</button></div>
            <p class="small text-danger mb-0" id="wa-error" role="alert"></p>
            <form method="POST" action="{{ route('app.channels.whatsapp') }}" id="wa-form">@csrf<input type="hidden" name="code"><input type="hidden" name="waba_id"><input type="hidden" name="phone_number_id"><input type="hidden" name="pin"></form>
          </div>
        @endif
        <details class="mt-2" @if (! $signup) open @endif><summary>Enter the details by hand</summary>
          <form method="POST" action="{{ route('app.channels.whatsapp') }}" class="row g-2 mt-1" autocomplete="off">@csrf
            <div class="col-md-6"><input class="form-control" name="phone_number_id" required inputmode="numeric" placeholder="Phone number ID" aria-label="Phone number ID"></div>
            <div class="col-md-6"><input class="form-control" name="waba_id" required inputmode="numeric" placeholder="WhatsApp Business account ID" aria-label="WhatsApp Business account ID"></div>
            <div class="col-12"><input class="form-control" type="password" name="token" required placeholder="Access token" aria-label="Access token" autocomplete="new-password"></div>
            <div class="col-12"><button class="btn btn-outline-primary">Check and connect</button></div>
          </form>
        </details>
      @else
        <form method="POST" action="{{ route('app.channels.start', $key) }}" class="mt-2">@csrf<button class="btn btn-primary">{{ $c ? 'Connect again' : 'Connect' }}</button></form>
      @endif
    @endif

    @unless ($soon)
      <details class="mt-3"><summary>Setup guide</summary><ol class="small mt-2 mb-0">@foreach ($guides[$key] as $step)<li class="mb-1">{{ $step }}</li>@endforeach</ol></details>
    @endunless
  </div></div></div>
@endforeach
</div>
@endsection
@if ($signup)
@push('scripts')
<script src="{{ asset('js/wa-signup.js') }}"></script>
@endpush
@endif
