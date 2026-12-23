@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', $title)
@section('content')
<div class="card"><div class="card-body">
  <form method="POST" action="{{ route('admin.legal.update', $slug) }}" novalidate>@csrf @method('PUT')
    <x-field name="title" label="Title" :value="$title" required />
    <div class="mb-3"><label class="form-label" for="body">Text</label>
      <textarea class="form-control @error('body') is-invalid @enderror" id="body" name="body" rows="24" required @cannot('legal.edit') readonly @endcannot>{{ old('body', $body) }}</textarea>
      @error('body')<div class="invalid-feedback">{{ $message }}</div>@enderror
      <div class="form-text">Start a line with ## to make a heading. Publishing creates a new version; older versions are kept.</div></div>
    @can('legal.edit')<button class="btn btn-primary" type="submit">Publish new version</button>@endcan
    <a class="btn btn-outline-secondary" href="{{ route('admin.legal.index') }}">Back</a>
  </form>
</div></div>
@if ($history->isNotEmpty())
<div class="card"><div class="card-header"><h2 class="h5 mb-0">Versions</h2></div><div class="card-body"><ul class="mb-0">
  @foreach ($history as $h)<li>Version {{ $h->version }}, published {{ $h->created_at->format('j M Y H:i') }} UTC</li>@endforeach
</ul></div></div>
@endif
@endsection
