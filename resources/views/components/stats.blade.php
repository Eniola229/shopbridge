@props(['items'])
<div class="row">
@foreach ($items as $label => $value)
    <div class="col-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-body-secondary">{{ $label }}</div><div class="h3 mt-1 mb-0">{{ is_string($value) ? $value : number_format($value) }}</div></div></div></div>
@endforeach
</div>
