@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', $skill->name)
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<p><a href="{{ route('admin.ai.skills.index') }}">All skills</a> &middot; {{ $tasks[$skill->task] ?? $skill->task }} &middot; {{ $skill->enabled ? 'On' : 'Off' }}</p>
<div class="card mb-3"><div class="card-body">
<form method="POST" action="{{ route('admin.ai.skills.update', $skill->id) }}">@csrf @method('PUT')
  <input class="form-control mb-2" name="name" value="{{ old('name', $skill->name) }}" aria-label="Name" required>
  <textarea class="form-control mb-2" name="instructions" rows="10" aria-label="Instructions" required>{{ old('instructions', $versions->first()->instructions) }}</textarea>
  <button class="btn btn-primary">Save draft</button>
</form>
<div class="d-flex gap-2 mt-2">
  @foreach (['toggle' => $skill->enabled ? 'Turn off' : 'Turn on', 'duplicate' => 'Duplicate'] + ($skill->is_system ? [] : ['delete' => 'Delete']) as $action => $label)
    <form method="POST" action="{{ route('admin.ai.skills.action', [$skill->id, $action]) }}" @if ($action === 'delete') onsubmit="return confirm('Delete this skill?')" @endif>@csrf<button class="btn btn-sm btn-outline-secondary">{{ $label }}</button></form>
  @endforeach
</div></div></div>
<div class="card mb-3"><div class="card-body"><h2 class="h6">Test the latest saved version</h2>
<form method="POST" action="{{ route('admin.ai.skills.action', [$skill->id, 'test']) }}" class="d-flex gap-2">@csrf<input class="form-control" name="message" value="{{ old('message') }}" aria-label="Test message" required><button class="btn btn-outline-primary">Test</button></form>
@if (session('reply'))<p class="mt-2 mb-0" style="white-space:pre-line">{{ session('reply') }}</p>@endif
</div></div>
<div class="card"><div class="card-body"><h2 class="h6">Versions</h2>
@foreach ($versions as $v)<div class="d-flex gap-2 align-items-center border-top py-2"><span class="flex-grow-1">Version {{ $v->number }}, {{ $v->author }}, {{ $v->created_at }}</span>
  @if ($v->id === $skill->published_version_id)<span class="badge text-bg-success">Live</span>@else
  <form method="POST" action="{{ route('admin.ai.skills.action', [$skill->id, 'publish']) }}">@csrf<input type="hidden" name="version" value="{{ $v->id }}"><button class="btn btn-sm btn-outline-primary">Publish</button></form>@endif
</div>@endforeach
</div></div>
@endsection
