@extends('layouts.site')
@section('content')
<article class="pz-section pz-wrap"><p><a href="{{ route('careers') }}">All roles</a></p><h1>{{ $a->title }}</h1><p>{{ collect([$a->category, $a->location])->filter()->join(', ') }}</p>
<div class="pz-rich">{!! \App\Support\RichText::render($a->body, $a->format) !!}</div>
@if ($a->status === 'published')
<h2>Apply</h2>
@if (session('status'))<p role="status">{{ session('status') }}</p>@endif
@if (session('error'))<p class="pz-err" role="alert">{{ session('error') }}</p>@endif
@if ($errors->any())<p class="pz-err" role="alert">{{ $errors->first() }}</p>@endif
<form method="POST" action="{{ route('careers.apply', $a->slug) }}" enctype="multipart/form-data">@csrf
  <p><label>Name<input class="pz-input" name="name" value="{{ old('name') }}" required></label></p>
  <p><label>Email<input class="pz-input" type="email" name="email" value="{{ old('email') }}" required></label></p>
  <p><label>Message<textarea class="pz-input" name="message" rows="5">{{ old('message') }}</textarea></label></p>
  <p><label>CV (PDF or Word, up to 5 MB)<input type="file" name="cv" accept=".pdf,.doc,.docx" required></label></p>
  <button class="pz-btn pz-btn-primary">Send application</button>
</form>
@else<p>This role is closed.</p>@endif
</article>
@endsection
