@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'autocomplete' => null, 'required' => false])
<div class="mb-3">
    <label class="form-label" for="f-{{ $name }}">{{ $label }}</label>
    <input id="f-{{ $name }}" class="form-control form-control-lg @error($name) is-invalid @enderror" type="{{ $type }}" name="{{ $name }}"
           value="{{ $type === 'password' ? '' : old($name, $value) }}" @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif @required($required)
           {{ $attributes }}>
    @error($name)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    @if ($hint)<div class="form-text">{{ $hint }}</div>@endif
</div>
