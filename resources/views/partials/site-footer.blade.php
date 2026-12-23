@php $foot = $c['footer'] ?? (require resource_path('content/marketing.php'))['footer']; $mark = \App\Support\Brand::logo('mark') ?: \App\Support\Brand::logo('dark'); @endphp
<footer class="pz-footer">
  <div class="pz-wrap">
    <div class="pz-footer-grid">
      <div class="pz-footer-brand">@if ($mark)<img src="{{ $mark }}" alt="{{ \App\Support\Brand::name() }}" class="pz-logo">@else<span class="pz-wordmark">{{ \App\Support\Brand::name() }}</span>@endif
        @if ($t = \App\Support\Brand::footerText())<p>{{ $t }}</p>@endif</div>
      @foreach ($foot as $title => $links)
        <nav aria-label="{{ $title }}"><div class="pz-foot-title">{{ $title }}</div>@foreach ($links as [$label, $path])<a href="{{ url($path) }}">{{ $label }}</a>@endforeach</nav>
      @endforeach
    </div>
    <div class="pz-footer-bottom">
      <span>&copy; {{ date('Y') }} {{ \App\Support\Brand::name() }}</span>
      @include('partials.social-icons')
      <button type="button" class="pz-linkbtn" data-cookie-settings>Cookie settings</button>
    </div>
  </div>
</footer>
