@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Availability check')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
<p>Test what a customer would be told when they send a picture or a link.</p>
@if (! $ready)<p class="alert alert-warning">The AI is not set up yet. Your administrator adds the key under Admin, AI.</p>@endif
<form method="POST" action="{{ route('app.availability.store') }}" id="check" data-presign="{{ route('app.uploads.presign') }}" data-complete="{{ route('app.uploads.complete') }}">@csrf
  <label class="form-label" for="file">Picture</label><input class="form-control mb-2" type="file" id="file" accept="image/png,image/jpeg,image/webp">
  <input type="hidden" name="image">
  <label class="form-label" for="link">Or a link</label><input class="form-control mb-2" type="url" id="link" name="link" value="{{ old('link') }}" placeholder="https://">
  <p class="small" role="status" data-note></p>
  <button class="btn btn-primary" @disabled(! $ready)>Check</button>
</form>
</div></div>
@if ($result)
<div class="card mt-3"><div class="card-body">
  <h2 class="h6">{{ $result['sure'] ? 'Answer' : 'Not certain' }}</h2><p>{{ $result['message'] }}</p>
  @unless ($result['sure'])<ul>@foreach ($result['matches'] as $m)<li><strong>{{ $m['name'] }}</strong>: {{ $m['detail'] }}</li>@endforeach</ul>@endunless
</div></div>
@endif
@endsection
@push('scripts')
<script src="{{ asset('js/uploader.js') }}"></script>
<script>
(function () {
  var form = document.getElementById('check'), file = document.getElementById('file'), note = form.querySelector('[data-note]');
  form.addEventListener('submit', function (e) {
    if (!file.files[0] || form.elements.image.value) return;
    e.preventDefault(); note.textContent = 'Uploading...';
    window.sbUpload(file.files[0], form.dataset, 'availability').then(function (r) { form.elements.image.value = r.key; form.elements.link.value = ''; form.submit(); })
      .catch(function (err) { note.textContent = err.message; });
  });
})();
</script>
@endpush
