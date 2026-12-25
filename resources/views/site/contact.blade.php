@extends('layouts.site')
@section('content')
@include('partials.page-media', ['key' => 'contact.hero', 'label' => 'Contact'])
<section class="pz-section pz-wrap"><div class="pz-center"><span class="pz-chip"><x-icon name="mail" /> Contact</span><h1>Write to us</h1><p class="pz-lead">Questions, problems or ideas. We read everything and reply by email.</p></div>
<div class="pz-prose" style="max-width:560px;margin-top:32px">
  @if (session('status'))<div class="pz-alert" role="status">{{ session('status') }}</div>@endif
  <form method="POST" action="{{ route('contact.store') }}" novalidate>@csrf
    <div class="pz-hp" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <div class="pz-field"><label for="name">Your name</label><input class="pz-input" id="name" name="name" value="{{ old('name') }}" required>@error('name')<div class="pz-err">{{ $message }}</div>@enderror</div>
    <div class="pz-field"><label for="email">Email</label><input class="pz-input" id="email" type="email" name="email" value="{{ old('email') }}" required>@error('email')<div class="pz-err">{{ $message }}</div>@enderror</div>
    <div class="pz-field"><label for="subject">Subject (optional)</label><input class="pz-input" id="subject" name="subject" value="{{ old('subject') }}"></div>
    <div class="pz-field"><label for="message">Message</label><textarea class="pz-textarea" id="message" name="message" required>{{ old('message') }}</textarea>@error('message')<div class="pz-err">{{ $message }}</div>@enderror</div>
    <button class="pz-btn pz-btn-primary pz-btn-lg" type="submit">Send message</button>
  </form></div></section>
@endsection
