@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'AI')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

<div class="card"><div class="card-body">
  <h2 class="h5">How it works</h2>
  <div class="row g-3">
    @foreach ([
      ['1', 'Add a model', 'Pick the company, paste the model ID and your API key. Add as many as you like.'],
      ['2', 'Choose who does what', 'For each AI feature, pick a model. If you pick nothing, it uses the default one.'],
      ['3', 'Tell it how to behave', 'Optional. Edit the written instructions for each feature under Instructions.'],
    ] as [$n, $title, $text])
      <div class="col-md-4 d-flex gap-3"><span class="badge rounded-pill text-bg-primary align-self-start fs-6">{{ $n }}</span><div><strong>{{ $title }}</strong><div class="small text-body-secondary">{{ $text }}</div></div></div>
    @endforeach
  </div>
  <a class="btn btn-outline-primary btn-sm mt-3" href="{{ route('admin.ai.skills.index') }}">Instructions (AI skills)</a>
</div></div>

<h2 class="h5 mt-4">1. Your models</h2>
@if (! $models)<div class="alert alert-warning">No model yet, so the AI features are off. Add your first one below.</div>@endif
@foreach ($models as $id => $m)
  <div class="card mb-2"><div class="card-body">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <div class="me-auto"><strong>{{ $m['name'] }}</strong> @if ($id === $defaultId)<span class="badge text-bg-success">Default</span>@endif
        <div class="small text-body-secondary">{{ $providers[$m['provider']][0] }} &middot; <code>{{ $m['model'] }}</code> &middot; key saved</div></div>
      @foreach (['test' => 'Test', 'default' => 'Make default', 'delete' => 'Delete'] as $action => $label)
        @continue($action === 'default' && $id === $defaultId)
        <form method="POST" action="{{ route('admin.ai.models.action', [$id, $action]) }}" @if ($action === 'delete') onsubmit="return confirm('Delete this model and its key?')" @endif>@csrf<button class="btn btn-sm {{ $action === 'delete' ? 'btn-outline-danger' : 'btn-outline-primary' }}">{{ $label }}</button></form>
      @endforeach
    </div>
    <details class="mt-2"><summary class="small">Edit</summary>
      @include('admin.ai.model-form', ['action' => route('admin.ai.models.update', $id), 'edit' => $m, 'uid' => $id])
    </details>
  </div></div>
@endforeach
<div class="card mt-3"><div class="card-body"><h3 class="h6">Add a model</h3>
  @include('admin.ai.model-form', ['action' => route('admin.ai.models.store'), 'edit' => null, 'uid' => 'new'])
</div></div>

<h2 class="h5 mt-4">2. Which model does each feature use?</h2>
<form method="POST" action="{{ route('admin.ai.tasks') }}">@csrf @method('PUT')
  @foreach ($tasks as $key => $label)
    <div class="card mb-2"><div class="card-body row g-2 align-items-end">
      <div class="col-lg-5"><strong>{{ $label }}</strong>
        @if (! $models)<span class="badge text-bg-warning">Needs a model</span>@elseif (! $live->has($key))<span class="badge text-bg-secondary">Turned off in Instructions</span>@else<span class="badge text-bg-success">On</span>@endif
        <div class="small text-body-secondary">{{ \App\Services\Ai\Skills::DESCRIPTIONS[$key] ?? '' }}</div></div>
      @foreach (['model' => ['Uses', 'Default model'], 'fallback' => ['If that fails, try', 'Nothing else']] as $field => [$title, $empty])
        @php $chosen = \App\Models\Setting::get("ai.task.$key.$field"); @endphp
        <div class="col-sm-6 col-lg"><label class="form-label small mb-1" for="{{ $key.$field }}">{{ $title }}</label>
          <select class="form-select" id="{{ $key.$field }}" name="tasks[{{ $key }}][{{ $field }}]" @disabled(! $models)><option value="">{{ $empty }}</option>
            @foreach ($models as $id => $m)<option value="{{ $id }}" @selected($chosen === $id)>{{ $m['name'] }}</option>@endforeach
          </select></div>
      @endforeach
    </div></div>
  @endforeach
  <button class="btn btn-primary" @disabled(! $models)>Save choices</button>
</form>
<p class="small text-body-secondary mt-3">These are the AI features built so far. New ones will appear here. The models you add must be chat models: they reply with text, and some can also read images.</p>
@endsection
