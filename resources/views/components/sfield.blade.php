@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'autocomplete' => null, 'required' => false])
<div class="pz-field">
    <label for="f-{{ $name }}">{{ $label }}</label>
    <input id="f-{{ $name }}" class="pz-input" type="{{ $type }}" name="{{ $name }}" value="{{ $type === 'password' ? '' : old($name, $value) }}" @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif @required($required) {{ $attributes }}>
    @error($name)<div class="pz-err">{{ $message }}</div>@enderror
    @if ($hint)<div style="color:var(--pz-muted);font-size:.9rem;margin-top:4px">{{ $hint }}</div>@endif
</div>
