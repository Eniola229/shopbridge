@extends('layouts.site')
@section('content')
@include('partials.page-media', ['key' => 'careers.hero', 'label' => 'Careers'])
<section class="pz-section pz-wrap"><h1>Careers</h1>
@forelse ($jobs as $j)<article><h2><a href="{{ route('careers.job', $j->slug) }}">{{ $j->title }}</a></h2><p>{{ collect([$j->category, $j->location])->filter()->join(', ') }}</p><p>{{ $j->summary }}</p></article>@empty<p>There are no open roles right now.</p>@endforelse
</section>
@endsection
