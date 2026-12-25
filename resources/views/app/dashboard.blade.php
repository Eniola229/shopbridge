@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Overview')
@section('heading', 'Hello, '.\Illuminate\Support\Str::of(auth('web')->user()->name)->before(' ').'. Here is what to do next.')
@section('content')
@include('partials.locked-channels')
@php $canManage = auth('web')->user()->canManageProducts(); @endphp
@if (auth('web')->user()->isBusinessOwner())
  @php $left = \App\Support\SetupSteps::remaining(auth('web')->user()->business()); @endphp
  @if (array_diff($left, ['welcome']))
    <div class="card mb-3"><div class="card-body"><h2 class="h6">Finish setting up</h2>
      @foreach (array_diff($left, ['welcome']) as $k)<a class="btn btn-sm btn-outline-primary me-2 mb-2" href="{{ route('app.setup', $k) }}">{{ \App\Support\SetupSteps::STEPS[$k][0] }}</a>@endforeach
    </div></div>
  @endif
@endif
@if ($canManage)
@php
  $steps = [
    ['Create account', 'user', true, route('app.profile')],
    ['Add a product', 'package', $stats['Products'] > 0, route('app.products.create')],
    ['Put it on sale', 'power', $stats['On sale'] > 0, route('app.products.index')],
  ];
  $cur = collect($steps)->search(fn ($s) => ! $s[2]);
@endphp
<ol class="pz-stepper" aria-label="Your progress">
  @foreach ($steps as $i => $st)
    <li class="{{ $st[2] ? 'done' : ($cur === $i ? 'current' : '') }}"><a href="{{ $st[3] }}"><span class="dot"><x-icon :name="$st[2] ? 'check' : $st[1]" /></span><span>{{ $st[0] }}</span></a></li>
  @endforeach
</ol>
<div class="pz-next"><x-mascot :size="96" mood="wave" class="pz-next-pip" />
  <div>
    <div class="pz-next-eyebrow">{{ $cur === false ? 'All set' : 'Your next step' }}</div>
    <h2>{{ $cur === false ? 'Your shop has products on sale.' : ($cur === 1 ? 'Add your first product' : 'Put a product on sale') }}</h2>
    <p>{{ $cur === false ? 'Keep your prices and stock up to date.' : 'It takes a few short steps, and you can change everything later.' }}</p>
  </div>
  <a class="btn btn-primary" href="{{ $cur === 2 ? route('app.products.index') : route('app.products.create') }}">{{ $cur === 2 ? 'Open products' : 'Add a product' }} <x-icon name="arrow-right" /></a>
</div>
@else
<div class="alert alert-info">You can look at products in this business. Ask the owner if you need to change them.</div>
@endif
<div class="pz-quick" aria-label="Things you can do now">
  @if ($canManage)<a href="{{ route('app.products.create') }}"><x-icon name="plus" /><strong>Add a product</strong><span>Step by step</span></a>@endif
  <a href="{{ route('app.products.index') }}"><x-icon name="package" /><strong>My products</strong><span>Prices and stock</span></a>
  <a href="{{ route('app.profile') }}"><x-icon name="user" /><strong>My profile</strong><span>Time zone, currency, theme</span></a>
  <a href="{{ route('help') }}"><x-icon name="circle-help" /><strong>Help</strong><span>Answers in plain words</span></a>
</div>
<div class="row">
  @foreach ($stats as $label => $value)
    <div class="col-6 col-lg-3"><div class="card"><div class="card-body"><div class="text-body-secondary">{{ $label }}</div><div class="h3 mt-1 mb-0" data-countup>{{ number_format($value) }}</div></div></div></div>
  @endforeach
</div>
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center"><h2 class="h5 mb-0">Recent products</h2>@if ($canManage)<a class="btn btn-primary btn-sm" href="{{ route('app.products.create') }}"><x-icon name="plus" /> New product</a>@endif</div>
  @if ($recent->isEmpty())
    <div class="card-body"><x-empty title="No products yet" text="Your products will show here." /></div>
  @else
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Name</th><th>Price</th><th>Stock</th><th>Status</th><th></th></tr></thead><tbody>
    @foreach ($recent as $p)
      <tr><td>{{ $p->name }}</td><td>{{ $p->currency }} {{ number_format($p->price_minor / 100, 2) }}</td><td>{{ $p->stock ?? 'Not tracked' }}</td>
        <td><span class="badge {{ $p->status === 'active' ? 'bg-success' : 'bg-secondary' }}">{{ $p->status === 'active' ? 'On sale' : 'Draft' }}</span></td>
        <td class="text-end">@if ($canManage)<a class="btn btn-outline-secondary btn-sm" href="{{ route('app.products.edit', $p) }}">Edit</a>@endif</td></tr>
    @endforeach
    </tbody></table></div>
  @endif
</div>
@endsection
