@extends('layouts.site')
@section('content')
@include('partials.page-media', ['key' => 'help.hero', 'label' => 'Help'])
<section class="pz-section pz-wrap pz-center"><span class="pz-chip"><x-icon name="circle-help" /> Help</span><h1>How can we help?</h1><p class="pz-lead">Quick answers in plain words.</p></section>
<section class="pz-wrap"><div class="pz-faq">@foreach ($c['faq'] as [$q, $a])<details name="faq" @if ($loop->first) open @endif><summary>{{ $q }}</summary><p>{{ $a }}</p></details>@endforeach</div></section>
<section class="pz-wrap"><div class="pz-cta pz-reveal"><x-mascot :size="110" mood="wave" /><h2>Still stuck?</h2><p>Write to us and we will reply by email.</p><a class="pz-btn pz-btn-primary pz-btn-lg" href="{{ route('contact') }}">Contact us</a></div></section>
@include('partials.channels', ['guide' => true])
@endsection
