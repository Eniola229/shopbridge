@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Related to '.$product->name)
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
<p>Pick up to 12 products to show with this one.</p>
<input class="form-control mb-3" type="search" placeholder="Filter" aria-label="Filter products" oninput="var q=this.value.toLowerCase();document.querySelectorAll('[data-name]').forEach(function(e){e.hidden=e.dataset.name.indexOf(q)<0})">
<form method="POST" action="{{ route('app.related.update', $product) }}">@csrf @method('PUT')
  @forelse ($others as $p)
    <label class="form-check" data-name="{{ strtolower($p->name) }}"><input class="form-check-input" type="checkbox" name="related[]" value="{{ $p->id }}" @checked(in_array($p->id, old('related', $chosen)))><span class="form-check-label">{{ $p->name }} @if ($p->category)<span class="text-body-secondary">({{ $p->category }})</span>@endif</span></label>
  @empty
    <p>Add another product first.</p>
  @endforelse
  <button class="btn btn-primary mt-3">Save</button>
</form>
</div></div>
@endsection
