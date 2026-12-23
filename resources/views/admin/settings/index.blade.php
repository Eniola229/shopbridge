@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Settings')
@section('content')
<div class="row">
  <div class="col-lg-7"><div class="card"><div class="card-header"><h2 class="h5 mb-0">Site details and social links</h2></div><div class="card-body">
    <form method="POST" action="{{ route('admin.settings.update') }}">@csrf @method('PUT')
      <x-field name="name" label="Site name" :value="\App\Support\Brand::name()" required />
      <x-field name="support_email" label="Contact form goes to" type="email" :value="\App\Support\Brand::supportEmail()" required />
      <x-field name="footer_text" label="Footer text" :value="\App\Support\Brand::footerText()" />
      @foreach (config('shopbridge.socials') as $network => $default)
        <div class="mb-3"><label class="form-label" for="s-{{ $network }}">{{ ucfirst($network) }} page</label><input class="form-control" type="url" id="s-{{ $network }}" name="socials[{{ $network }}]" value="{{ old('socials.'.$network, $socials[$network] ?? '') }}"></div>
      @endforeach
      @can('settings.edit')<button class="btn btn-primary" type="submit">Save</button>@endcan
    </form></div></div></div>
  <div class="col-lg-5">
    @can('settings.edit')
    <div class="card"><div class="card-header"><h2 class="h5 mb-0">Connection tests</h2></div><div class="card-body d-flex gap-2 flex-wrap">
      <form method="POST" action="{{ route('admin.settings.r2') }}">@csrf<button class="btn btn-outline-primary" type="submit">Test R2 storage</button></form>
      <form method="POST" action="{{ route('admin.settings.mail') }}">@csrf<button class="btn btn-outline-primary" type="submit">Send me a test email</button></form>
    </div></div>
    @endcan
    <div class="card"><div class="card-header"><h2 class="h5 mb-0">Latest emails</h2></div><div class="card-body">
      @forelse ($emails as $e)<div class="d-flex justify-content-between gap-2 border-bottom py-1"><span class="text-break">{{ $e->subject }}<div class="small text-body-secondary">{{ $e->recipient }}</div></span><span class="small">{{ $e->status }}</span></div>
      @empty<p class="text-body-secondary mb-0">No emails sent yet.</p>@endforelse
    </div></div>
  </div>
</div>
@endsection
