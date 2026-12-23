@extends('layouts.site')
@section('content')
<section class="pz-section pz-wrap pz-center"><span class="pz-chip">{{ $f['chip'] }}</span><h1>{{ $f['title'] }}</h1><p class="pz-lead">{{ $f['intro'] }}</p>
  <p><a class="pz-btn pz-btn-primary pz-btn-lg" href="{{ route('register') }}">Get started</a></p>
  <div class="pz-hero-media"><x-media :slot_key="'features.'.$slug" tint="1" :label="$f['title']" /></div></section>
<section class="pz-wrap"><div class="pz-cards">@foreach ($f['benefits'] as [$t, $d])<div class="pz-card pz-reveal"><h3>{{ $t }}</h3><p>{{ $d }}</p></div>@endforeach</div></section>
<section class="pz-section pz-wrap"><div class="pz-prose"><h2>What you get</h2><ul>@foreach ($f['bullets'] as $b)<li>{{ $b }}</li>@endforeach</ul>
</div></section>
<section class="pz-wrap"><div class="pz-cta"><h2>Ready when you are.</h2><p>Create your account and add your first product.</p><a class="pz-btn pz-btn-primary pz-btn-lg" href="{{ route('register') }}">Get started</a></div></section>
@endsection
