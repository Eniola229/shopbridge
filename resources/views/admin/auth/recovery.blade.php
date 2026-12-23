@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Save your recovery codes')
@section('content')
<div class="card"><div class="card-body">
    <p>Each code works once if you lose your phone. <strong>They are shown only now.</strong> Save them in a password manager.</p>
    <div class="row g-2 mb-3" style="max-width:420px">
        @foreach ($codes as $code)<div class="col-6"><div class="pz-code border rounded p-2 text-center user-select-all">{{ $code }}</div></div>@endforeach
    </div>
    <a class="btn btn-primary" href="{{ route('admin.dashboard') }}">I have saved them</a>
</div></div>
@endsection
