@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Website media')
@section('content')
<p id="media-msg" class="alert alert-info d-none" role="status"></p>
<div class="row" id="media" data-presign="{{ route('admin.media.presign') }}" data-complete="{{ route('admin.media.complete') }}">
  @foreach ($slots as $slot => $label)
  @php $m = \App\Support\Media::get($slot); @endphp
  <div class="col-md-6 col-xl-4"><div class="card"><div class="card-body">
    <h2 class="h6">{{ $label }}</h2>
    @if (! $m)<p class="text-muted">Nothing uploaded yet.</p>
    @elseif ($m['kind'] === 'video')<video src="{{ $m['url'] }}" class="w-100 mb-2" controls muted></video>
    @else<img src="{{ $m['url'] }}" alt="{{ $label }}" class="img-fluid mb-2" style="max-height:160px">@endif
    <input type="file" class="form-control" data-slot="{{ $slot }}" aria-label="Upload {{ $label }}" accept="image/png,image/jpeg,image/webp{{ str_starts_with($slot, 'brand.') ? '' : ',video/mp4' }}">
    @if ($m)<form method="POST" action="{{ route('admin.media.destroy') }}" class="mt-2">@csrf @method('DELETE')<input type="hidden" name="slot" value="{{ $slot }}"><button class="btn btn-sm btn-outline-danger">Remove</button></form>@endif
  </div></div></div>
  @endforeach
</div>
@endsection
@push('scripts')<script src="{{ asset('dashboard/js/admin-media.js') }}"></script>@endpush
