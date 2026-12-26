@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'QR and website ordering')
@section('content')
@if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
@if (session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
<div class="card"><div class="card-body">
  <form method="POST" action="{{ route('app.shop.update') }}" class="mb-3">@csrf
    <p>Public ordering is {{ $shop->web_ordering ? 'on' : 'off' }}.</p>
    <button class="btn btn-primary" name="web_ordering" value="{{ $shop->web_ordering ? 0 : 1 }}">Turn {{ $shop->web_ordering ? 'off' : 'on' }}</button>
  </form>
  @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
  @if ($slug)
  <form method="POST" action="{{ route('app.shop.rename') }}" class="d-flex gap-2 align-items-center mb-1">@csrf
    <input class="form-control w-auto" name="slug" value="{{ $slug }}" aria-label="Store name in the address" required><span>.{{ config('shopbridge.store_domain') }}</span>
    <button class="btn btn-outline-primary">Change</button></form>
  <p class="small text-body-secondary">Changing it breaks old links and printed QR codes.</p>
  @endif
  <p><a href="{{ $url }}">{{ $url }}</a></p>
  <div class="bg-white d-inline-block p-2">{!! $qr !!}</div>
  <form method="GET" class="d-flex gap-2 my-3"><input class="form-control w-auto" name="table" value="{{ $table }}" maxlength="30" placeholder="Table number (optional)" aria-label="Table number"><button class="btn btn-outline-primary">Make QR code</button></form>
  <p>Add this to your website to show an Order button:</p>
  <pre><code>&lt;script src="{{ asset('js/shop-button.js') }}" data-shop="{{ $storeUrl }}"&gt;&lt;/script&gt;</code></pre>
</div></div>
@include('app.shop.chat')
@endsection
