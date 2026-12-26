@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Channels')
@section('content')
@php
  $provider = config('channels.provider_name');
  // What gets connected, what to have ready, what to do on the sign-in page, and a limit worth knowing.
  $guides = [
    'whatsapp' => ['account' => 'WhatsApp Business account', 'before' => ['A Facebook login that manages your business.', 'A phone number to use for WhatsApp.'], 'there' => 'Sign in with Facebook, then choose your business and phone number.', 'note' => 'You can start a reply only within 24 hours of the customer’s last message.'],
    'instagram' => ['account' => 'Instagram business or creator account', 'before' => ['Switch your Instagram account to a business or creator account.', 'In the Instagram app settings, allow connected tools to access messages.'], 'there' => 'Sign in with that Instagram account and approve access.', 'note' => null],
    'messenger' => ['account' => 'Facebook Page', 'before' => ['A Facebook Page where you have full control.'], 'there' => 'Sign in with Facebook and pick that Page.', 'note' => null],
    'x' => ['account' => 'X business account', 'before' => ['The login for your business account on X.'], 'there' => 'Sign in to X and approve access.', 'note' => 'Messages in encrypted X Chat may not arrive here.'],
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
      <form method="POST" action="{{ route('app.channels.start', $key) }}" class="mt-2" id="connect-{{ $key }}">@csrf<button class="btn btn-primary" data-connect="connect-dialog-{{ $key }}">{{ $c ? 'Connect again' : 'Connect' }}</button></form>
      <dialog class="pz-connect" id="connect-dialog-{{ $key }}" aria-labelledby="connect-title-{{ $key }}">
        <h2 id="connect-title-{{ $key }}">Connect your {{ $guides[$key]['account'] }}</h2>
        <p>You will be redirected to <strong>{{ $provider }}</strong>, our connection provider, to sign in and connect your {{ $guides[$key]['account'] }}. You come back here when you finish.</p>
        <h3>Have this ready</h3>
        <ul>@foreach ($guides[$key]['before'] as $item)<li>{{ $item }}</li>@endforeach</ul>
        <h3>On the next screen</h3>
        <p>{{ $guides[$key]['there'] }}</p>
        @if ($guides[$key]['note'])<p class="pz-note">{{ $guides[$key]['note'] }}</p>@endif
        @if (in_array($key, ['whatsapp', 'instagram', 'messenger']) && auth('web')->user()->business()->web_ordering)
          <h3>Asked for a website?</h3>
          <p>If Facebook asks for your website and you do not have one, use your store link:</p>
          <div class="d-flex gap-2 mb-3">
            <input class="form-control" readonly value="{{ \App\Services\PxxlHostnames::storeUrl($business) }}" aria-label="Your store link" onfocus="this.select()">
            <button type="button" class="btn btn-outline-primary" data-copy="{{ \App\Services\PxxlHostnames::storeUrl($business) }}">Copy</button>
          </div>
        @endif
        <div class="pz-connect-actions">
          <button type="button" class="btn btn-outline-secondary" data-close>Cancel</button>
          <button type="submit" class="btn btn-primary" form="connect-{{ $key }}">Continue to {{ $provider }}</button>
        </div>
      </dialog>
    @endif

    @unless ($unavailable)
      <details class="pz-guide">
        <summary>Setup guide</summary>
        <ol>
          <li><strong>Get ready</strong>@foreach ($guides[$key]['before'] as $item)<span>{{ $item }}</span>@endforeach</li>
          <li><strong>Press Connect</strong><span>You will be redirected to {{ $provider }}, our connection provider, to connect your {{ $guides[$key]['account'] }}.</span></li>
          <li><strong>Sign in and approve</strong><span>{{ $guides[$key]['there'] }}</span></li>
          <li><strong>Test it</strong><span>Back here, send a message from another account and check your inbox.</span></li>
        </ol>
        @if ($guides[$key]['note'])<p class="pz-note">{{ $guides[$key]['note'] }}</p>@endif
      </details>
    @endunless
  </div></div></div>
@endforeach
</div>
<style>
.pz-guide{margin-top:1rem;border:1px solid var(--bs-border-color);border-radius:12px}
.pz-guide summary{padding:.7rem 1rem;font-weight:600;cursor:pointer}
.pz-guide[open] summary{border-bottom:1px solid var(--bs-border-color)}
.pz-guide ol{list-style:none;counter-reset:step;margin:0;padding:1rem}
.pz-guide li{counter-increment:step;position:relative;padding:0 0 1rem 2.5rem;font-size:.875rem}
.pz-guide li:last-child{padding-bottom:0}
.pz-guide li::before{content:counter(step);position:absolute;left:0;top:0;width:1.6rem;height:1.6rem;border-radius:50%;display:grid;place-items:center;background:var(--bs-primary-bg-subtle);color:var(--bs-primary-text-emphasis);font-weight:600}
.pz-guide li:not(:last-child)::after{content:"";position:absolute;left:.8rem;top:1.9rem;bottom:.3rem;width:1px;background:var(--bs-border-color)}
.pz-guide li strong,.pz-guide li span{display:block}
.pz-guide li span{color:var(--bs-secondary-color)}
.pz-note{margin:0 1rem 1rem;padding:.6rem .8rem;border-radius:8px;background:var(--bs-tertiary-bg);font-size:.8125rem}
.pz-connect{width:min(460px,calc(100vw - 32px));max-height:calc(100dvh - 32px);margin:auto;padding:1.5rem;border:1px solid var(--bs-border-color-translucent);border-radius:18px;background:var(--bs-body-bg);color:var(--bs-body-color);box-shadow:0 20px 50px rgba(0,0,0,.25)}
.pz-connect::backdrop{background:rgba(0,0,0,.5)}
.pz-connect h2{font-size:1.2rem;font-weight:600;margin-bottom:.75rem}
.pz-connect h3{font-size:.875rem;font-weight:600;margin:1rem 0 .35rem}
.pz-connect ul{padding-left:1.1rem;margin:0}
.pz-connect .pz-note{margin:1rem 0 0}
.pz-connect-actions{display:flex;justify-content:flex-end;flex-wrap:wrap;gap:.5rem;margin-top:1.5rem}
</style>
<script>
document.querySelectorAll('[data-connect]').forEach((button) => {
  const box = document.getElementById(button.dataset.connect);
  if (!box.showModal) return;
  // Open the explanation first. "Continue" inside it sends the form.
  button.addEventListener('click', (e) => { e.preventDefault(); box.showModal(); });
  box.querySelector('[data-close]').addEventListener('click', () => box.close());
});
</script>
@endsection

@push('scripts')
<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-copy]');
  if (!b) return;
  var input = b.previousElementSibling;
  function done() { b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy'; }, 2000); }
  function fallback() { input.select(); if (document.execCommand('copy')) done(); }
  if (navigator.clipboard) navigator.clipboard.writeText(b.dataset.copy).then(done, fallback); else fallback();
});
</script>
@endpush
