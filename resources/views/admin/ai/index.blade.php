@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'AI')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

<div class="card"><div class="card-body">
  <h2 class="h5">How it works</h2>
  <div class="row g-3">
    @foreach ([
      ['1', 'Save your key', 'Paste it under AI company keys. For Gemini, the models are added for you.'],
      ['2', 'Choose who does what', 'For each AI feature, pick a model. If you pick nothing, it uses the default one.'],
      ['3', 'Tell it how to behave', 'Optional. Edit the written instructions for each feature under Instructions.'],
    ] as [$n, $title, $text])
      <div class="col-md-4 d-flex gap-3"><span class="badge rounded-pill text-bg-primary align-self-start fs-6">{{ $n }}</span><div><strong>{{ $title }}</strong><div class="small text-body-secondary">{{ $text }}</div></div></div>
    @endforeach
  </div>
  <div class="mt-3"><a class="btn btn-outline-primary btn-sm" href="{{ route('admin.ai.skills.index') }}">Instructions (AI skills)</a> <a class="btn btn-outline-primary btn-sm" href="{{ route('admin.ai.usage') }}">Usage and cost</a></div>
</div></div>

<div class="card mt-4"><div class="card-body">
  <h2 class="h5">AI company keys</h2>
  <p class="small text-body-secondary">One key works for all of that company’s models. Saving a Google key sets up the Gemini models for you.</p>
  @foreach ($providers as $p => [$label])
    @continue($p === 'custom')
    <form class="row g-2 align-items-center mb-2" method="POST" action="{{ route('admin.ai.provider-key') }}">@csrf @method('PUT')
      <input type="hidden" name="provider" value="{{ $p }}">
      <label class="col-md-4" for="pk-{{ $p }}">{{ $label }} @if (in_array($p, $savedKeys, true))<span class="badge text-bg-success">Key saved</span>@endif</label>
      <div class="col-md-6"><input class="form-control" id="pk-{{ $p }}" name="key" type="password" autocomplete="new-password" maxlength="500" placeholder="{{ in_array($p, $savedKeys, true) ? 'Paste a new key, or save empty to remove' : 'Paste API key' }}"></div>
      <div class="col-md-2"><button class="btn btn-primary btn-sm">Save</button></div>
    </form>
  @endforeach
</div></div>

<h2 class="h5 mt-4">1. Your models</h2>
@if (! $models)<div class="alert alert-warning">No model yet, so the AI features are off. Save your Google (Gemini) key above and the Gemini models are added for you.</div>@endif
@foreach ($models as $id => $m)
  <div class="card mb-2"><div class="card-body">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <div class="me-auto"><strong>{{ $m['name'] }}</strong> @if ($id === $defaultId)<span class="badge text-bg-success">Default</span>@endif
        <div class="small text-body-secondary">{{ $providers[$m['provider']][0] }} &middot; <code>{{ $m['model'] }}</code> &middot; {{ $kinds[$m['kind']][0] }} &middot; {{ $m['has_key'] ? 'own key' : (in_array($m['provider'], $savedKeys, true) ? 'company key' : 'no key') }}{{ $m['enabled'] ? '' : ' · switched off' }}</div></div>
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
  @foreach ($tasks as $key => [$label, $kind, $about])
    @php $fit = array_filter($models, fn ($m) => $m['kind'] === $kind); $get = fn ($f) => \App\Models\Setting::get("ai.task.$key.$f"); @endphp
    <div class="card mb-2"><div class="card-body row g-2 align-items-end">
      <div class="col-lg-4"><strong>{{ $label }}</strong> @if (! $fit)<span class="badge text-bg-warning">Needs a model: {{ $kinds[$kind][0] }}</span>@endif
        <div class="small text-body-secondary">{{ $about }}</div></div>
      @foreach (['model' => ['Uses', $kind === 'chat' ? 'Default model' : 'First one of this kind'], 'fallback' => ['Then try', 'Nothing'], 'fallback2' => ['Then', 'Nothing']] as $field => [$title, $empty])
        @continue($kind !== 'chat' && $field !== 'model')
        <div class="col-sm-4 col-lg"><label class="form-label small mb-1" for="{{ $key.$field }}">{{ $title }}</label>
          <select class="form-select" id="{{ $key.$field }}" name="tasks[{{ $key }}][{{ $field }}]"><option value="">{{ $empty }}</option>
            @foreach ($fit as $id => $m)<option value="{{ $id }}" @selected($get($field) === $id)>{{ $m['name'] }}</option>@endforeach
          </select></div>
      @endforeach
      @if ($kind === 'chat')
        <details class="col-12"><summary class="small">Temperature, token limit, timeout</summary><div class="row g-2 mt-1">
          @foreach (['temperature' => ['Temperature (0 to 2)', '0.1'], 'max_tokens' => ['Most tokens in a reply', '1'], 'timeout' => ['Timeout in seconds', '1']] as $f => [$title, $step])
            <div class="col-sm-4"><label class="form-label small" for="{{ $key.$f }}">{{ $title }}</label><input class="form-control" id="{{ $key.$f }}" type="number" step="{{ $step }}" name="tasks[{{ $key }}][{{ $f }}]" value="{{ $get($f) }}"></div>
          @endforeach
        </div></details>
      @endif
    </div></div>
  @endforeach
  <button class="btn btn-primary">Save choices</button>
</form>

<h2 class="h5 mt-4">3. Switches</h2>
<form method="POST" action="{{ route('admin.ai.switches') }}" class="card"><div class="card-body">@csrf @method('PUT')
  <label class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="kill" value="1" @checked(\App\Models\Setting::bool('ai.kill'))> <span class="form-check-label"><strong>Emergency stop:</strong> no new AI work of any kind</span></label>
  <p class="mb-1">Switch off for every user:</p>
  @foreach (\App\Http\Controllers\Admin\AiController::SWITCHES as $key => $label)<label class="form-check"><input class="form-check-input" type="checkbox" name="off[]" value="{{ $key }}" @checked(($switches[$key] ?? 'active') !== 'active')> <span class="form-check-label">{{ $label }}</span></label>@endforeach
  <p class="mb-1 mt-2">Switch off a whole provider:</p>
  @foreach ($providers as $key => [$label])<label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="providers[]" value="{{ $key }}" @checked(in_array($key, $providersOff))> <span class="form-check-label">{{ $label }}</span></label>@endforeach
  <p class="small text-body-secondary mt-2">One model can be switched off in its own settings above. Which plans include each feature is set under Features.</p>
  <button class="btn btn-primary">Save switches</button>
</div></form>

<h2 class="h5 mt-4">4. Spending caps (US dollars)</h2>
<form method="POST" action="{{ route('admin.ai.caps') }}" class="card"><div class="card-body">@csrf @method('PUT')
  <p class="small text-body-secondary">AI stops at a cap, and admins with AI access are emailed at 80%. Empty means no cap; 0 means nothing may be spent.
    @if ($caps['platform_month'] === null)<strong>AI video stays unavailable until a monthly platform cap is set.</strong>@endif</p>
  <div class="row g-2">
    @foreach (['platform_day' => 'Whole platform, a day', 'platform_month' => 'Whole platform, a month', 'user_day' => 'Each account, a day', 'user_month' => 'Each account, a month'] as $f => $label)
      <div class="col-sm-6 col-lg-3"><label class="form-label small" for="{{ $f }}">{{ $label }}</label><input class="form-control" id="{{ $f }}" name="{{ $f }}" type="number" step="0.01" min="0" value="{{ $caps[$f] }}"></div>
    @endforeach
  </div>
  @foreach ($plans as $plan)
    <div class="row g-2 mt-1"><div class="col-sm-4 align-self-end">All accounts on {{ $plan->name }} together</div>
      @foreach (['day' => 'A day', 'month' => 'A month'] as $f => $label)<div class="col-sm-4"><label class="form-label small" for="{{ $plan->id.$f }}">{{ $label }}</label><input class="form-control" id="{{ $plan->id.$f }}" name="plan[{{ $plan->id }}][{{ $f }}]" type="number" step="0.01" min="0" value="{{ $caps['plan'][$plan->id][$f] ?? '' }}"></div>@endforeach
    </div>
  @endforeach
  <label class="form-check mt-3"><input class="form-check-input" type="checkbox" name="rollover" value="1" @checked(\App\Models\Setting::bool('ai.video_rollover'))> <span class="form-check-label">Carry unused video seconds into the next month (one month only)</span></label>
  <button class="btn btn-primary mt-2">Save caps</button>
</div></form>
@endsection
