@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Notifications and email')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body"><h2 class="h6">Send a notification</h2>
<form method="POST" action="{{ route('admin.notices.broadcast') }}" class="row g-2">@csrf
  <div class="col-md-4"><input class="form-control" name="title" placeholder="Title" aria-label="Title" maxlength="120" required></div>
  <div class="col-md-8"><input class="form-control" name="body" placeholder="Message" aria-label="Message" maxlength="290" required></div>
  <div class="col-md-4"><input class="form-control" name="url" placeholder="Link, for example /help" aria-label="Link"></div>
  <div class="col-md-4"><select class="form-select" name="audience" aria-label="Audience"><option value="all">Everyone</option>@foreach ($plans as $p)<option value="plan:{{ $p->id }}">{{ $p->name }} plan owners</option>@endforeach @foreach ($countries as $code => $country)<option value="country:{{ $code }}">{{ $country }}</option>@endforeach</select></div>
  <div class="col-md-4"><input type="datetime-local" class="form-control" name="scheduled_at" aria-label="Send at (UTC)"></div>
  <label class="form-check ms-2"><input type="checkbox" class="form-check-input" name="email" value="1"> Also email people who accept news</label>
  <div><button class="btn btn-primary">Schedule</button></div>
</form>
<table class="table mt-3"><thead><tr><th>Title</th><th>Audience</th><th>Sent to</th><th>Read</th><th>Clicked</th></tr></thead><tbody>
@forelse ($broadcasts as $b)<tr><td>{{ $b->title }}</td><td>{{ \Illuminate\Support\Str::before($b->audience, ':') }}</td><td>{{ $b->sent_at ? $b->recipients : 'Waiting' }}</td><td>{{ $b->read }}</td><td>{{ $b->clicked }}</td></tr>@empty<tr><td colspan="5">None yet.</td></tr>@endforelse
</tbody></table></div></div>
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
