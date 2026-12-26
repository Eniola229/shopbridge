@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Notifications and email')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body"><h2 class="h6">{{ $edit ? 'Edit notification' : 'Send a notification' }}</h2>
<form method="POST" action="{{ $edit ? route('admin.notices.update', $edit->id) : route('admin.notices.broadcast') }}" class="row g-2" id="notice-form">@csrf
  @if ($edit) @method('PUT') @endif
  <div class="col-md-4"><input class="form-control" name="title" value="{{ old('title', $edit->title ?? '') }}" placeholder="Title" aria-label="Title" maxlength="120" required></div>
  <div class="col-md-8"><input class="form-control" name="body" value="{{ old('body', $edit->body ?? '') }}" placeholder="Message" aria-label="Message" maxlength="290" required></div>
  <div class="col-md-4"><input class="form-control" name="url" value="{{ old('url', $edit->url ?? '') }}" placeholder="Link, for example /help" aria-label="Link"></div>
  <div class="col-md-4"><select class="form-select" name="audience" aria-label="Audience"><option value="all">Everyone</option>@foreach ($plans as $p)<option value="plan:{{ $p->id }}" @selected(old('audience', $edit->audience ?? '') === 'plan:'.$p->id)>{{ $p->name }} plan owners</option>@endforeach @foreach ($countries as $code => $country)<option value="country:{{ $code }}" @selected(old('audience', $edit->audience ?? '') === 'country:'.$code)>{{ $country }}</option>@endforeach</select></div>
  <div class="col-md-4"><input type="datetime-local" class="form-control" name="scheduled_at" aria-label="Send at" value="{{ old('scheduled_at', $edit ? \Illuminate\Support\Carbon::parse($edit->scheduled_at, 'UTC')->format('Y-m-d\TH:i') : '') }}" @if ($edit && ! old('scheduled_at')) data-utc="{{ \Illuminate\Support\Carbon::parse($edit->scheduled_at, 'UTC')->toIso8601String() }}" @endif><input type="hidden" name="tz" id="notice-tz"><div class="form-text">Send at, your time. Leave empty to send now.</div></div>
  <div class="col-12"><label class="form-check"><input type="checkbox" class="form-check-input" name="popup" value="1" id="popup-on" @checked($errors->any() ? old('popup') : ($edit->popup ?? false))> Show as a pop-up on the user dashboard</label></div>
  <fieldset class="col-12 row g-2 m-0 p-0" id="popup-fields" hidden>
    <div class="col-md-6"><label class="form-label" for="popup-file">Picture or video (optional)</label><input type="file" class="form-control" id="popup-file" accept="image/png,image/jpeg,image/webp,image/gif,video/mp4,video/webm">@if ($edit?->media_key)<label class="form-check mt-1"><input type="checkbox" class="form-check-input" name="remove_media" value="1"> Remove the current {{ str_starts_with($edit->media_type, 'video/') ? 'video' : 'picture' }}. Choosing a new file replaces it.</label>@endif<input type="hidden" name="media_key" id="popup-key"><div class="form-text" id="popup-state" role="status">Pictures up to 5 MB, MP4 or WebM videos up to 50 MB.</div></div>
    <div class="col-md-6"><label class="form-label" for="popup-button">Button text (optional)</label><input class="form-control" id="popup-button" name="button_label" value="{{ old('button_label', $edit->button_label ?? '') }}" maxlength="40" placeholder="Learn more"><div class="form-text">The button opens the link above. Without a link it is not shown.</div></div>
  </fieldset>
  <label class="form-check ms-2"><input type="checkbox" class="form-check-input" name="email" value="1" @checked($errors->any() ? old('email') : ($edit->email ?? false))> Also email people who accept news</label>
  <div><button class="btn btn-primary">{{ $edit ? 'Save changes' : 'Schedule' }}</button>@if ($edit) <a class="btn btn-link" href="{{ route('admin.notices.index') }}">Cancel</a>@endif</div>
</form>
<div class="table-responsive"><table class="table mt-3"><thead><tr><th>Title</th><th>Audience</th><th>Date</th><th>Sent to</th><th>Read</th><th>Clicked</th><th><span class="visually-hidden">Actions</span></th></tr></thead><tbody>
@forelse ($broadcasts as $b)<tr><td>{{ $b->title }} @if ($b->popup)<span class="badge text-bg-secondary">Pop-up</span>@endif</td><td>{{ \Illuminate\Support\Str::before($b->audience, ':') }}</td><td>@php($when = \Illuminate\Support\Carbon::parse($b->sent_at ?? $b->scheduled_at, 'UTC')){{ $b->sent_at ? 'Sent' : 'Due' }} <time class="local-time" datetime="{{ $when->toIso8601String() }}">{{ $when->format('j M Y, H:i') }} UTC</time></td><td>{{ $b->sent_at ? $b->recipients : 'Waiting' }}</td><td>{{ $b->read }}</td><td>{{ $b->clicked }}</td><td class="text-end text-nowrap">@if (! $b->sent_at)<a class="btn btn-sm btn-outline-primary" href="{{ route('admin.notices.index', ['edit' => $b->id]) }}">Edit</a> <form class="d-inline" method="POST" action="{{ route('admin.notices.destroy', $b->id) }}" onsubmit="return confirm('Delete this notification?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>@endif</td></tr>@empty<tr><td colspan="7">None yet.</td></tr>@endforelse
</tbody></table></div></div></div>
<div class="card"><div class="card-body"><h2 class="h6">Reminders and triggers</h2>
@foreach ($triggers as $t)<form method="POST" action="{{ route('admin.notices.trigger', $t->id) }}" class="row g-2 mb-2">@csrf @method('PUT')
  <div class="col-md-2"><label class="form-check"><input type="checkbox" class="form-check-input" name="enabled" value="1" @checked($t->enabled)> {{ str_replace('_', ' ', $t->key) }}</label></div>
  <div class="col-md-3"><input class="form-control" name="title" value="{{ $t->title }}" aria-label="Title" required></div>
  <div class="col-md-6"><input class="form-control" name="body" value="{{ $t->body }}" aria-label="Message" required></div>
  <div class="col-md-1"><button class="btn btn-sm btn-outline-primary">Save</button></div></form>@endforeach
<p class="small text-body-secondary mb-0">New order notices use their own title with the order number. Turning a reminder off stops it.</p>
</div></div>
<div class="card"><div class="card-body"><h2 class="h6">Email templates</h2><p class="text-body-secondary">Change the subject or add a note under any email. Empty keeps the built-in wording.</p>
@foreach ($emails as $key => $t)<details class="mb-2"><summary>{{ \Illuminate\Support\Str::headline($key) }}</summary>
<form method="POST" action="{{ route('admin.notices.email', $key) }}" class="row g-2 mt-1">@csrf @method('PUT')
  <div class="col-md-6"><input class="form-control" name="subject" value="{{ $t->subject ?? '' }}" placeholder="Subject" aria-label="Subject"></div>
  <div class="col-12"><textarea class="form-control" name="note" rows="2" placeholder="Extra note" aria-label="Extra note">{{ $t->note ?? '' }}</textarea></div>
  <div class="d-flex gap-2"><button class="btn btn-sm btn-primary">Save</button><button class="btn btn-sm btn-outline-secondary" name="test" value="1">Save and send test</button></div></form></details>@endforeach
</div></div>
@endsection
@push('scripts')
<script>
(() => {
  const form = document.getElementById('notice-form'), on = document.getElementById('popup-on'), fields = document.getElementById('popup-fields');
  const file = document.getElementById('popup-file'), key = document.getElementById('popup-key'), state = document.getElementById('popup-state');
  const button = form.querySelector('button:not([type="button"])');
  // The saved time is UTC. The date box needs it in your local time.
  const at = form.elements.scheduled_at;
  if (at.dataset.utc) { const d = new Date(at.dataset.utc); at.value = new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16); }
  const toggle = () => { fields.hidden = !on.checked; };
  on.addEventListener('change', toggle);
  document.getElementById('notice-tz').value = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
  document.querySelectorAll('time.local-time').forEach(t => { t.textContent = new Date(t.dateTime).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }); });
  toggle();
  const post = async (url, body) => {
    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify(body) });
    const j = await r.json();
    if (!r.ok) throw new Error(j.message);
    return j;
  };
  file.addEventListener('change', async () => {
    const f = file.files[0];
    key.value = '';
    if (!f) return;
    button.disabled = true;
    try {
      state.textContent = 'Uploading';
      const signed = await post(@json(route('admin.notices.presign', [], false)), { type: f.type, size: f.size });
      const put = await fetch(signed.url, { method: 'PUT', headers: { 'Content-Type': f.type }, body: f });
      if (!put.ok) throw new Error('R2 refused the file. Check the CORS rule.');
      key.value = (await post(@json(route('admin.notices.complete', [], false)), {})).key;
      state.textContent = 'Uploaded';
    } catch (err) { file.value = ''; state.textContent = err.message || 'Upload failed'; }
    button.disabled = false;
  });
})();
</script>
@endpush
