@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Files for '.$product->name)
@section('content')
<div class="card"><div class="card-body">
  <p>Buyers get a private link to these files when their order is marked paid. Each link works {{ config('shopbridge.digital.max_downloads') }} times and expires after {{ config('shopbridge.digital.expiry_days') }} days.</p>
  @if ($ready)
    <input class="form-control mb-2" type="file" id="digital-file" accept=".pdf,.zip,.epub,.mp3,.mp4,.jpg,.jpeg,.png" aria-label="Choose a file"
           data-presign="{{ route('app.files.presign', $product) }}" data-complete="{{ route('app.files.complete', $product) }}">
    <div class="small mb-3" id="file-status" role="status">PDF, ZIP, EPUB, MP3, MP4, JPG or PNG, up to {{ config('shopbridge.digital.max_mb') }} MB.</div>
  @else
    <div class="alert alert-warning">Private file storage is not set up yet. Add R2_PRIVATE_BUCKET to the .env file.</div>
  @endif
  @forelse ($files as $f)
    <div class="d-flex justify-content-between align-items-center border rounded-4 p-3 mb-2"><span class="text-break">{{ $f->name }} <small class="text-body-secondary">{{ number_format($f->size / 1048576, 1) }} MB</small></span>
      <form method="POST" action="{{ route('app.files.destroy', [$product, $f->id]) }}" onsubmit="return confirm('Remove this file?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Remove</button></form></div>
  @empty
    <x-empty title="No files yet" text="Add the file your buyers should receive." />
  @endforelse
</div></div>
@endsection
@push('scripts')
<script src="{{ asset('js/uploader.js') }}"></script>
<script src="{{ asset('js/digital-upload.js') }}"></script>
@endpush
