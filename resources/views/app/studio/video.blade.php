@extends('layouts.dashboard', ['area' => 'app'])
@section('title', $p->title)
@section('content')
@php
  $busy = in_array($p->status, ['generating', 'combining']);
  $pendingSeconds = $scenes->where('status', '!=', 'ready')->sum('seconds');
  $url = fn ($k) => \App\Services\Ai\Media\MediaPipeline::url($k);
@endphp
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<p><a href="{{ route('app.videos.index') }}">All videos</a></p>
@if ($p->error)<div class="alert alert-danger">{{ $p->error }}</div>@endif
@if ($busy)<div class="alert alert-info" data-pending>{{ $p->status === 'generating' ? 'Making the scenes' : 'Putting the video together' }}. This page updates by itself.</div>@endif
@if ($p->final_key)
<div class="card"><div class="card-body"><h2 class="h5">Finished video</h2>
  <video controls playsinline style="max-width:100%;max-height:60vh" src="{{ $url($p->final_key) }}"></video>
  <p class="mb-0"><a href="{{ $url($p->final_key) }}" target="_blank" rel="noopener">Open the file</a>. It is also in your library.</p></div></div>
@endif

<div class="card"><div class="card-body">
  <h2 class="h5">Storyboard</h2>
  @if ($p->concept)<p>{{ $p->concept }}</p>@endif
  <form method="POST" action="{{ route('app.videos.update', $p->id) }}">@csrf @method('PUT')
    <fieldset @disabled($busy || ! $rules)>
      @php $rows = $scenes->values()->all(); if ($rules && count($rows) < $rules['scenes']) { $rows[] = null; } @endphp
      @foreach ($rows as $i => $s)
        <div class="border rounded p-2 mb-2">
          <input type="hidden" name="scenes[{{ $i }}][id]" value="{{ $s?->id }}">
          <div class="d-flex gap-2 align-items-center mb-1">
            <label class="small" for="pos{{ $i }}">Order</label><input class="form-control form-control-sm" style="width:5rem" type="number" min="1" max="40" id="pos{{ $i }}" name="scenes[{{ $i }}][position]" value="{{ $i + 1 }}">
            <label class="small" for="sec{{ $i }}">Seconds</label><select class="form-select form-select-sm" style="width:6rem" id="sec{{ $i }}" name="scenes[{{ $i }}][seconds]">@foreach ($rules['durations'] ?? [$s?->seconds] as $d)<option @selected($s?->seconds === $d)>{{ $d }}</option>@endforeach</select>
            @if ($s)<span class="badge text-bg-{{ $s->status === 'ready' ? 'success' : ($s->status === 'failed' ? 'danger' : 'secondary') }} ms-auto">{{ ['pending' => 'Not made', 'running' => 'Being made', 'ready' => 'Made', 'failed' => 'Failed'][$s->status] }}</span>@endif
          </div>
          <textarea class="form-control" name="scenes[{{ $i }}][description]" rows="2" maxlength="1500" aria-label="Scene {{ $i + 1 }}" placeholder="{{ $s ? '' : 'Add another scene (optional)' }}">{{ $s?->description }}</textarea>
          <div class="small text-body-secondary">Empty the text to remove a scene.</div>
          @if ($s?->error)<div class="small text-danger">{{ $s->error }}</div>@endif
          @if ($s?->video_key)<video controls playsinline preload="none" style="max-width:240px" src="{{ $url($s->video_key) }}"></video>@endif
        </div>
      @endforeach
      @if ($voice)
        <label class="form-label" for="voice_text">Voiceover (leave empty for none)</label><textarea class="form-control mb-2" id="voice_text" name="voice_text" rows="3" maxlength="1500">{{ $p->voice_text }}</textarea>
        @if ($captions)<label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="captions" value="1" @checked($p->captions)> <span class="form-check-label">Add captions of the voiceover</span></label>@endif
      @endif
      <button class="btn btn-outline-primary">Save storyboard</button>
    </fieldset>
  </form>
</div></div>

@if (! $busy && $rules)
<div class="card"><div class="card-body">
  <h2 class="h5">Make the video</h2>
  <form method="POST" action="{{ route('app.videos.generate', $p->id) }}">@csrf
    @foreach ($scenes->where('status', 'ready') as $s)
      <label class="form-check"><input class="form-check-input" type="checkbox" name="redo[]" value="{{ $s->id }}" data-seconds="{{ $s->seconds }}"> <span class="form-check-label">Make scene {{ $s->position }} again ({{ $s->seconds }} seconds)</span></label>
    @endforeach
    <p class="mt-2 mb-1">This uses <strong id="cost">{{ $pendingSeconds }}</strong> video seconds. Making a scene again uses its seconds again.
      {{ $limit === null ? '' : max(0, $limit - $used).' of '.$limit.' seconds are left.' }}</p>
    <label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="confirm" value="1" required> <span class="form-check-label">Yes, use these seconds</span></label>
    <button class="btn btn-primary">Make video</button>
  </form>
  @if ($scenes->isNotEmpty() && $scenes->every(fn ($s) => $s->status === 'ready') && ! $p->final_key)
    <form method="POST" action="{{ route('app.videos.combine', $p->id) }}" class="mt-2">@csrf<button class="btn btn-outline-primary">Put together again (uses no seconds)</button></form>
  @endif
</div></div>
@endif
@if (! $busy)<form method="POST" action="{{ route('app.videos.destroy', $p->id) }}" onsubmit="return confirm('Delete this project?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete project</button></form>@endif
@endsection
@push('scripts')
<script>
(function () {
  var cost = document.getElementById('cost'), base = {{ (int) $pendingSeconds }};
  document.querySelectorAll('input[name="redo[]"]').forEach(function (box) {
    box.addEventListener('change', function () {
      var total = base;
      document.querySelectorAll('input[name="redo[]"]:checked').forEach(function (b) { total += Number(b.dataset.seconds); });
      cost.textContent = total;
    });
  });
  if (document.querySelector('[data-pending]')) setTimeout(function () { location.reload(); }, 10000);
})();
</script>
@endpush
