@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', $item ? 'Edit newsletter' : 'New newsletter')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@if (! $item && count($templates))<p>Start from a template: @foreach ($templates as $t)<a class="me-2" href="{{ route('admin.newsletters.create', ['from' => $t->id]) }}">{{ $t->subject }}</a>@endforeach</p>@endif
<form method="POST" id="nl" action="{{ $item ? route('admin.newsletters.update', $item->id) : route('admin.newsletters.store') }}">@csrf <input type="hidden" name="_method" id="nl-method" value="{{ $item ? 'PUT' : 'POST' }}">
<div class="card"><div class="card-body row g-3">
  <div class="col-md-6"><label class="form-label" for="subject">Subject</label><input class="form-control" id="subject" name="subject" maxlength="190" value="{{ old('subject', $subject) }}" required></div>
  <div class="col-md-6"><label class="form-label" for="subject_b">Second subject for an A/B test (optional)</label><input class="form-control" id="subject_b" name="subject_b" maxlength="190" value="{{ old('subject_b', $item->subject_b ?? '') }}"></div>
</div></div>
<div class="card"><div class="card-body"><label class="form-label" for="body">Newsletter</label>
  <p class="text-body-secondary small">Use the toolbar to format text, add pictures, links, tables and buttons. {name}, {email} and {app} are replaced for each reader.</p>
  <textarea class="form-control" id="body" name="body" rows="18" data-rich data-merge="{name},{email},{app}">{{ old('body', $body) }}</textarea>
</div></div>
<div class="card"><div class="card-body row g-3">
  <div class="col-md-4"><label class="form-label" for="plan">Plan</label><select class="form-select" id="plan" name="segment[plan]"><option value="">Any</option>@foreach ($plans as $p)<option value="{{ $p->id }}" @selected(($segment['plan'] ?? '') === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
  @foreach (['country' => ['Country code', 'text'], 'language' => ['Language code', 'text'], 'joined_from' => ['Signed up from', 'date'], 'joined_to' => ['Signed up to', 'date']] as $k => [$l, $t])
  <div class="col-md-4"><label class="form-label" for="{{ $k }}">{{ $l }}</label><input type="{{ $t }}" class="form-control" id="{{ $k }}" name="segment[{{ $k }}]" value="{{ $segment[$k] ?? '' }}"></div>@endforeach
  <div class="col-md-4"><label class="form-label" for="scheduled_at">Send at, UTC (empty: now)</label><input type="datetime-local" class="form-control" id="scheduled_at" name="scheduled_at"></div>
  <label class="form-check col-12 ms-2"><input type="checkbox" class="form-check-input" name="show_in_blog" value="1" @checked(old('show_in_blog', $item->show_in_blog ?? false))> Also use as a blog post when it is sent</label>
  <div class="d-flex flex-wrap gap-2">
    <button class="btn btn-outline-primary" name="action" value="save">Save draft</button>
    <button class="btn btn-outline-secondary" name="action" value="test">Send test to me</button>
    <button class="btn btn-outline-secondary" name="action" value="template">Save as template</button>
    <button class="btn btn-outline-success" name="action" value="blog">{{ $onBlog ? 'Update the blog post' : 'Save and publish on blog now' }}</button>
    <button class="btn btn-primary" name="action" value="send" onclick="return confirm('Send this to everyone selected?')">Schedule</button>
    <span id="saved" class="text-body-secondary align-self-center" role="status"></span>
  </div>
</div></div>
</form>
@endsection
@include('admin.partials.editor')
@push('scripts')
<script>
(function () {
  const form = document.getElementById('nl');
  let dirty = false, busy = false;
  form.addEventListener('input', () => { dirty = true; });
  document.addEventListener('rich:change', () => { dirty = true; });
  // Autosave, drafts only: saving would take a scheduled newsletter off the schedule.
  if (@json(! $item || $item->status === 'draft')) setInterval(async () => {
    if (!dirty || busy || !document.getElementById('subject').value) return;
    busy = true; dirty = false;
    const data = new FormData(form); data.set('action', 'autosave');
    try {
      const r = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
      if (!r.ok) throw new Error();
      const j = await r.json();
      form.action = j.action; document.getElementById('nl-method').value = 'PUT';
      document.getElementById('saved').textContent = 'Saved ' + j.saved + ' UTC';
    } catch (e) { dirty = true; document.getElementById('saved').textContent = 'Not saved yet'; }
    busy = false;
  }, 15000);
})();
</script>
@endpush
