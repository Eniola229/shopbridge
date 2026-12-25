@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Features')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<p>Set what each plan includes. An empty number means no limit. Features marked "Later" are saved now and take effect when that part is built.</p>
@if ($features->isEmpty())<p class="alert alert-warning">No features yet. Run the FeatureSeeder.</p>@endif
<div class="row">
@foreach ($plans as $p)
  <div class="col-lg-4"><div class="card mb-3"><div class="card-body">
    <h2 class="h5">{{ $p->name }}</h2>
    <form method="POST" action="{{ route('admin.features.update', $p) }}">@csrf @method('PUT')
      @foreach ($features->groupBy('area') as $area => $rows)
        <h3 class="h6 mt-3">{{ $area }}</h3>
        @foreach ($rows as $f)
          @php $cell = $cells->get($p->id.'|'.$f->key); @endphp
          <div class="d-flex gap-2 align-items-center mb-1">
            <label class="form-check flex-grow-1 mb-0"><input class="form-check-input" type="checkbox" name="on[{{ $f->key }}]" value="1" @checked($cell?->enabled)> <span class="form-check-label">{{ $f->name }} @unless (in_array($f->key, \App\Services\Features::ENFORCED, true))<span class="badge text-bg-light">Later</span>@endunless</span></label>
            @if ($f->unit)<input class="form-control form-control-sm" style="width:90px" type="number" min="0" name="quota[{{ $f->key }}]" value="{{ $cell?->quota }}" aria-label="{{ $f->name }} limit for {{ $p->name }}">@endif
          </div>
        @endforeach
      @endforeach
      <button class="btn btn-primary mt-3">Save {{ $p->name }}</button>
    </form>
  </div></div></div>
@endforeach
</div>
<div class="card"><div class="card-body"><h2 class="h5">Pause or retire for everyone</h2>
@foreach ($features as $f)
  <form method="POST" action="{{ route('admin.features.status', $f->key) }}" class="row g-2 mb-2">@csrf
    <div class="col-md-3">{{ $f->name }}</div>
    <div class="col-md-2"><select class="form-select form-select-sm" name="status" aria-label="Status">@foreach (['active', 'paused', 'retired'] as $s)<option value="{{ $s }}" @selected($f->status === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
    <div class="col-md-4"><input class="form-control form-control-sm" name="message" value="{{ $f->message }}" placeholder="Public message" aria-label="Public message"></div>
    <div class="col-md-2"><input class="form-control form-control-sm" type="datetime-local" name="resume_at" value="{{ $f->resume_at ? substr(str_replace(' ', 'T', $f->resume_at), 0, 16) : '' }}" aria-label="Resume at (UTC)"></div>
    <div class="col-md-1"><button class="btn btn-sm btn-outline-primary">Save</button></div>
  </form>
@endforeach
</div></div>
@endsection
