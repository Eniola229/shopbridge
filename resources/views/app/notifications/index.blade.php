@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Notifications')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
  <form method="POST" action="{{ route('app.notifications.read') }}" class="text-end">@csrf<button class="btn btn-sm btn-outline-secondary">Mark all as read</button></form>
  @forelse ($notices as $n)
    <a class="d-block py-2 border-bottom text-reset text-decoration-none" href="{{ route('app.notifications.open', $n->id) }}"><span class="{{ $n->read_at ? '' : 'fw-bold' }}">{{ $n->title }}</span><span class="d-block text-body-secondary">{{ $n->body }}</span><small class="text-body-secondary">{{ \Illuminate\Support\Carbon::parse($n->created_at)->diffForHumans() }}</small></a>
  @empty
    <p class="mb-0">Nothing yet.</p>
  @endforelse
  {{ $notices->links() }}
</div></div>
<div class="card"><div class="card-body"><h2 class="h6">Preferences</h2>
  <form method="POST" action="{{ route('app.notifications.preferences') }}">@csrf @method('PUT')
    @foreach (['reminders' => 'Setup reminders', 'email' => 'Email me important notices', 'push' => 'Browser notices'] as $k => $label)
      <label class="form-check"><input type="checkbox" class="form-check-input" name="{{ $k }}" value="1" @checked($prefs[$k])> {{ $label }}</label>
    @endforeach
    <label class="form-check mb-3"><input type="checkbox" class="form-check-input" name="marketing" value="1" @checked(auth('web')->user()->marketing_opt_in)> News and offers from {{ config('shopbridge.name') }}</label>
    <div class="row g-3">
      @foreach (['quiet_from' => 'Quiet from (hour)', 'quiet_to' => 'Quiet until (hour)'] as $k => $label)<div class="col-md-3"><label class="form-label" for="{{ $k }}">{{ $label }}</label><input type="number" min="0" max="23" class="form-control" id="{{ $k }}" name="{{ $k }}" value="{{ $prefs[$k] }}" required></div>@endforeach
      <div class="col-md-3"><label class="form-label" for="language">Language (two letters)</label><input class="form-control" id="language" name="language" maxlength="2" value="{{ auth('web')->user()->language }}" required></div>
    </div>
    <button class="btn btn-primary mt-3">Save</button>
  </form>
  @if ($push)<button type="button" class="btn btn-outline-primary mt-3" id="push-on" data-key="{{ $push }}">Turn on notices in this browser</button><p id="push-state" class="small text-body-secondary" role="status"></p>@endif
</div></div>
@endsection
@push('scripts')
<script>
document.getElementById('push-on')?.addEventListener('click', async (e) => {
  const say = (t) => { document.getElementById('push-state').textContent = t; };
  try {
    if (!('serviceWorker' in navigator && 'PushManager' in window)) return say('This browser cannot show notices.');
    if (await Notification.requestPermission() !== 'granted') return say('Notices are blocked in your browser settings.');
    await navigator.serviceWorker.register('/sw.js');
    const reg = await navigator.serviceWorker.ready;
    const raw = atob(e.target.dataset.key.replace(/-/g, '+').replace(/_/g, '/'));
    const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: Uint8Array.from(raw, (c) => c.charCodeAt(0)) });
    const r = await fetch(@json(route('app.notifications.push', [], false)), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ endpoint: sub.endpoint }) });
    say(r.ok ? 'Notices are on.' : 'Could not turn notices on.');
  } catch (err) { say('Could not turn notices on.'); }
});
</script>
@endpush
