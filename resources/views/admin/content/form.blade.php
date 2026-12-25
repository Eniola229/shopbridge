@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', ($item ? 'Edit ' : 'New ').strtolower($label))
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@php
  $fields = ['title' => $type === 'faq' ? 'Question' : 'Title']
    + ($type === 'faq' ? [] : ['slug' => 'Address (leave empty to make one)', 'category' => $type === 'job' ? 'Team' : 'Category', 'summary' => 'Short summary'])
    + ($type === 'post' ? ['author' => 'Author', 'cover_url' => 'Cover picture link (https)'] : [])
    + ($type === 'help' ? ['video_url' => 'Video link (https)'] : [])
    + ($type === 'job' ? ['location' => 'Location'] : []);
  $saved = old('body', isset($item) ? (($item->format ?? 'markdown') === 'html' ? $item->body : \App\Support\RichText::render($item->body, 'markdown')) : '');
  $places = old('places', explode(',', (string) ($item->places ?? ($item ? '' : 'help,popup'))));
@endphp
<div class="card"><div class="card-body">@if ($type === 'post')@include('partials.content-upload')@endif<form method="POST" action="{{ $item ? route('admin.content.update', $item->id) : route('admin.content.store') }}" class="row g-3">@csrf @if ($item) @method('PUT') @endif
  <input type="hidden" name="type" value="{{ $type }}">
  @foreach ($fields as $f => $l)<div class="{{ $type === 'faq' ? 'col-12' : 'col-md-6' }}"><label class="form-label" for="{{ $f }}">{{ $l }}</label><input class="form-control" id="{{ $f }}" name="{{ $f }}" value="{{ old($f, $item->{$f} ?? '') }}"></div>@endforeach
  @if ($type === 'help')<div class="col-md-6"><label class="form-label" for="context">Also link it from</label><select class="form-select" id="context" name="context"><option value="">Help centre and pop-up only</option>@foreach ($pages as $k => $l)<option value="{{ $k }}" @selected(old('context', $item->context ?? '') === $k)>{{ $l }}</option>@endforeach
    @if (($item->context ?? '') && ! isset($pages[$item->context]))<option value="{{ $item->context }}" selected>{{ $item->context }}</option>@endif</select></div>@endif
  @if ($type === 'faq')<fieldset class="col-md-9"><legend class="form-label fs-6">Show on</legend>@foreach (\App\Support\HelpCentre::PLACES as $k => $l)<label class="form-check form-check-inline"><input type="checkbox" class="form-check-input" name="places[]" value="{{ $k }}" @checked(in_array($k, $places, true))> {{ $l }}</label>@endforeach</fieldset>
  <div class="col-md-3"><label class="form-label" for="sort">Order (small first)</label><input type="number" min="0" class="form-control" id="sort" name="sort" value="{{ old('sort', $item->sort ?? 100) }}"></div>@endif
  @if ($type === 'job')<div class="col-md-6"><label class="form-label" for="employment">Type</label><select class="form-select" id="employment" name="employment">@foreach (['FULL_TIME' => 'Full time', 'PART_TIME' => 'Part time', 'CONTRACTOR' => 'Contract', 'INTERN' => 'Internship'] as $k => $l)<option value="{{ $k }}" @selected(old('employment', $item->employment ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>@endif
  <div class="col-12"><label class="form-label" for="body">{{ $type === 'faq' ? 'Answer' : 'Text' }}</label><textarea class="form-control" id="body" name="body" rows="18" data-rich>{{ $saved }}</textarea></div>
  <div class="col-md-4"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status">@foreach (['draft', 'published', 'closed'] as $s)<option value="{{ $s }}" @selected(old('status', $item->status ?? ($type === 'faq' ? 'published' : 'draft')) === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
  <div class="col-md-4"><label class="form-label" for="published_at">Publish at, UTC (a later time schedules it)</label><input type="datetime-local" class="form-control" id="published_at" name="published_at" value="{{ old('published_at', ($item->published_at ?? null) ? \Illuminate\Support\Carbon::parse($item->published_at)->format('Y-m-d\TH:i') : '') }}"></div>
  <div><button class="btn btn-primary">Save</button></div>
</form></div></div>
@endsection
@include('admin.partials.editor')
