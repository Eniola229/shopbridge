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
  <div class="col-md-6"><label class="form-label" for="key-{{ $uid }}">API key</label><input class="form-control" id="key-{{ $uid }}" name="key" type="password" autocomplete="new-password" maxlength="500" @required(! $edit)>
    @if ($edit)<div class="form-text">Leave empty to keep the saved key.</div>@endif</div>
  <div class="col-md-6"><label class="form-label" for="base-{{ $uid }}">API address (only for "Other")</label><input class="form-control" id="base-{{ $uid }}" name="base_url" type="url" value="{{ $val('base_url') }}" placeholder="https://api.example.com/v1"></div>
  <div class="col-12"><button class="btn btn-primary">{{ $edit ? 'Save changes' : 'Add model' }}</button></div>
</form>
