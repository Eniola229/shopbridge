@extends('layouts.site')
@push('head')<link rel="stylesheet" href="{{ asset('css/content.css') }}?v=1">@endpush
@section('content')
<div class="pz-wrap ct-body ct-job" style="padding-top:40px">
<article class="ct-read"><p class="ct-crumb"><a href="{{ route('careers') }}">All roles</a></p><h1>{{ $a->title }}</h1><p class="ct-muted">{{ collect([$a->category, $a->location])->filter()->join(', ') }}</p>
<div class="pz-rich">{!! \App\Support\RichText::render($a->body, $a->format) !!}</div></article>
<aside class="ct-apply">
@if ($a->status === 'published')
<h2 class="ct-h2">Apply for this role</h2>
@if (session('status'))<p role="status">{{ session('status') }}</p>@endif
@if (session('error'))<p class="pz-err" role="alert">{{ session('error') }}</p>@endif
@if ($errors->any())<p class="pz-err" role="alert">{{ $errors->first() }}</p>@endif
<form method="POST" action="{{ route('careers.apply', $a->slug) }}" enctype="multipart/form-data">@csrf
  <label>Name<input class="pz-input" name="name" value="{{ old('name') }}" autocomplete="name" required></label>
  <label>Email<input class="pz-input" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
  <label>Message<textarea class="pz-input" name="message" rows="5">{{ old('message') }}</textarea></label>
  <label>CV (PDF or Word, up to 5 MB)<input type="file" name="cv" accept=".pdf,.doc,.docx" required></label>
  <button class="pz-btn pz-btn-primary pz-btn-block">Send application</button>
</form>
@else<p>This role is closed.</p>@endif
</aside>
</div>
@endsection
