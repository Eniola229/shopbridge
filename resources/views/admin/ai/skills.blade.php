@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'AI skills')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card mb-3"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Skill</th><th>Feature</th><th>State</th></tr></thead><tbody>
@foreach ($skills as $s)<tr><td><a href="{{ route('admin.ai.skills.edit', $s->id) }}">{{ $s->name }}</a></td><td>{{ $tasks[$s->task] ?? $s->task }}</td><td>{{ ! $s->enabled ? 'Off' : ($s->published_version_id ? 'Live' : 'Draft') }}</td></tr>@endforeach
</tbody></table></div></div>
<div class="card"><div class="card-body"><h2 class="h6">New skill</h2>
<form method="POST" action="{{ route('admin.ai.skills.store') }}">@csrf
  <input class="form-control mb-2" name="name" value="{{ old('name') }}" placeholder="Name" aria-label="Name" required>
  <select class="form-select mb-2" name="task" aria-label="Feature">@foreach ($tasks as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select>
  <textarea class="form-control mb-2" name="instructions" rows="5" placeholder="Instructions (markdown)" aria-label="Instructions" required>{{ old('instructions') }}</textarea>
  <button class="btn btn-primary">Create draft</button>
</form></div></div>
@endsection
