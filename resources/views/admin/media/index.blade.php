@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Website media')
@section('content')
<p id="media-msg" class="alert alert-info d-none" role="status"></p>
<form method="GET" class="d-flex gap-2 flex-wrap mb-3">
  <select class="form-select w-auto" name="page" aria-label="Page"><option value="">All pages</option>@foreach ($pages as $k => $v)<option value="{{ $k }}" @selected(request('page') === $k)>{{ $v }}</option>@endforeach</select>
  <label class="form-check align-self-center mb-0"><input class="form-check-input" type="checkbox" name="empty" value="1" @checked(request()->boolean('empty'))> <span class="form-check-label">Empty only</span></label>
  <button class="btn btn-outline-primary">Filter</button>
</form>
@if (! $slots)<p>No slots match.</p>@endif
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
