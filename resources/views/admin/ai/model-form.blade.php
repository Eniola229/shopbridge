{{-- Used to add a model and to edit one. Old input is only put back into the "add" form. --}}
@php $val = fn (string $k, $d = '') => $edit ? ($edit[$k] ?? $d) : old($k, $d); @endphp
<form method="POST" action="{{ $action }}" class="row g-2 mt-1">@csrf @if ($edit) @method('PUT') @endif
  <div class="col-md-4"><label class="form-label" for="provider-{{ $uid }}">Company</label>
    <select class="form-select" id="provider-{{ $uid }}" name="provider" required data-provider>
      @foreach ($providers as $key => [$label])<option value="{{ $key }}" @selected($val('provider', 'anthropic') === $key)>{{ $label }}</option>@endforeach
    </select></div>
  <div class="col-md-4"><label class="form-label" for="model-{{ $uid }}">Model ID</label><input class="form-control" id="model-{{ $uid }}" name="model" value="{{ $val('model') }}" required maxlength="150" placeholder="e.g. claude-sonnet-5-6">
    <div class="form-text">Copy it exactly from the company's model list.</div></div>
  <div class="col-md-4"><label class="form-label" for="name-{{ $uid }}">Your name for it</label><input class="form-control" id="name-{{ $uid }}" name="name" value="{{ $val('name') }}" required maxlength="60" placeholder="e.g. Fast helper"></div>
  <div class="col-md-6"><label class="form-label" for="key-{{ $uid }}">API key</label><input class="form-control" id="key-{{ $uid }}" name="key" type="password" autocomplete="new-password" maxlength="500" >
    <div class="form-text">Leave empty to use the company key{{ $edit ? ' or keep this model’s own' : '' }}.</div></div>
  <div class="col-md-6"><label class="form-label" for="base-{{ $uid }}">API address (only for "Other")</label><input class="form-control" id="base-{{ $uid }}" name="base_url" type="url" value="{{ $val('base_url') }}" placeholder="https://api.example.com/v1"></div>
  <div class="col-md-4"><label class="form-label" for="kind-{{ $uid }}">What it does</label>
    <select class="form-select" id="kind-{{ $uid }}" name="kind" required>@foreach ($kinds as $k => [$label, $per])<option value="{{ $k }}" @selected($val('kind', 'chat') === $k)>{{ $label }} (priced per {{ $per }})</option>@endforeach</select></div>
  <div class="col-md-4"><label class="form-label" for="price-{{ $uid }}">Price in US dollars</label><input class="form-control" id="price-{{ $uid }}" name="price" type="number" step="any" min="0" value="{{ $val('price') }}">
    <div class="form-text">Per unit shown in "What it does". For chat: per million input tokens.</div></div>
  <div class="col-md-4"><label class="form-label" for="out-{{ $uid }}">Chat only: price per million output tokens</label><input class="form-control" id="out-{{ $uid }}" name="price_out" type="number" step="any" min="0" value="{{ $val('price_out') }}"></div>
  <div class="col-md-4"><label class="form-label" for="dur-{{ $uid }}">Video only: lengths it can make</label><input class="form-control" id="dur-{{ $uid }}" name="durations" value="{{ $val('durations') }}" placeholder="5,10"></div>
  <div class="col-md-4"><label class="form-label" for="h-{{ $uid }}">Video only: resolution (p)</label><input class="form-control" id="h-{{ $uid }}" name="height" type="number" value="{{ $val('height') }}" placeholder="1080"></div>
  <div class="col-md-4"><label class="form-label" for="if-{{ $uid }}">Video from picture: picture field</label><select class="form-select" id="if-{{ $uid }}" name="image_field">@foreach (['image_url', 'start_image_url'] as $f)<option @selected($val('image_field', 'image_url') === $f)>{{ $f }}</option>@endforeach</select>
    <div class="form-text">Shown on the model's API page.</div></div>
  <div class="col-12">
    <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="send_aspect" value="1" @checked($val('send_aspect', true))> <span class="form-check-label">Video only: the model accepts aspect_ratio</span></label>
    <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="enabled" value="1" @checked($val('enabled', true))> <span class="form-check-label">Switched on</span></label>
  </div>
  <div class="col-12"><button class="btn btn-primary">{{ $edit ? 'Save changes' : 'Add model' }}</button></div>
</form>
