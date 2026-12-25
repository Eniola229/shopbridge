@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'AI videos')
@section('content')
<link rel="stylesheet" href="{{ asset('css/studio.css') }}?v=1">
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<form class="st" method="POST" action="{{ route('app.videos.store') }}" id="st">@csrf
  <aside class="st-panel">
    @include('app.studio.head', ['tab' => 'videos'])
    <div class="st-scroll">
      @if ($rules)
        @foreach (['length' => ['Length', $rules['lengths'], ' seconds'], 'aspect' => ['Shape', $rules['ratios'], '']] as $name => [$title, $options, $unit])
          <details open><summary>{{ $title }}</summary><div class="st-pills">
            @foreach ($options as $o)<label><input type="radio" name="{{ $name }}" value="{{ $o }}" data-chip="{{ $o.$unit }}" @checked((string) old($name, $options[array_key_first($options)]) === (string) $o)><span>{{ $o.$unit }}</span></label>@endforeach
          </div></details>
        @endforeach
      @endif
    </div>
  </aside>
  <div class="st-main">
    <section class="st-canvas">
      @if (! $rules)<div class="alert alert-warning">{{ $problem }} <a href="{{ route('app.billing.plans') }}">See plans</a></div>@endif
      @forelse ($projects as $p)
        <div class="d-flex justify-content-between bg-body rounded p-2 mb-2"><a href="{{ route('app.videos.show', $p->id) }}">{{ $p->title }}</a><span class="small text-body-secondary">{{ ['draft' => 'Draft', 'storyboard' => 'Storyboard', 'generating' => 'Making scenes', 'combining' => 'Putting together', 'ready' => 'Ready', 'failed' => 'Needs attention'][$p->status] }}</span></div>
      @empty
        <div class="st-empty"><x-icon name="film" /><h2>Get started</h2><p>Pick a length and shape, then describe your video.</p></div>
      @endforelse
      <div class="st-chips mt-auto" id="st-chips" aria-live="polite"></div>
    </section>
    @if ($rules)
    <div class="st-prompt">
      <input class="st-line fw-semibold mb-1" name="title" required maxlength="190" value="{{ old('title') }}" placeholder="Name your video" aria-label="Name">
      <textarea name="objective" rows="2" required maxlength="2000" aria-label="What should the video do?" placeholder="What should the video do? For example, a short advert for our new soap">{{ old('objective') }}</textarea>
      <img id="pic-preview" alt="Chosen picture" hidden>
      <input type="hidden" name="source" id="source" value="{{ old('source') }}">
      <div class="st-row">
        <span class="st-gap"></span>
        <a class="st-pill" href="{{ route('app.billing.plans') }}">{{ $limit === null ? 'No limit' : max(0, $limit - $used).' seconds left' }}</a>
        <label class="st-btn" title="Add a product picture"><x-icon name="paperclip" /><span class="visually-hidden">Add a product picture</span><input class="visually-hidden" type="file" id="pic" accept="image/png,image/jpeg,image/webp" data-library="product"></label>
        <button class="st-btn st-send" aria-label="Plan the storyboard" title="Plan the storyboard"><x-icon name="arrow-up" /></button>
      </div>
    </div>
    @endif
  </div>
</form>
@endsection
@push('scripts')
@include('app.studio.picker')
<script src="{{ asset('js/studio.js') }}?v=1"></script>
@endpush
