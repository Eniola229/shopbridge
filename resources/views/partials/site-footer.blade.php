@php
  $content = $c ?? (require resource_path('content/marketing.php'));
  $mark = \App\Support\Brand::logo('mark') ?: \App\Support\Brand::logo('dark');
  $email = \App\Support\Brand::supportEmail();
@endphp
<footer class="pz-footer">
  <div class="pz-wrap">
    <div class="pz-footer-cta">
      <div><div class="pz-footer-cta-title">{{ $content['hero']['title'] }}</div><p>{{ $content['how'][0][1] }}</p></div>
      <div class="pz-footer-cta-actions">
        <a class="pz-btn pz-btn-primary" href="{{ url('register') }}">{{ $content['hero']['cta'] }}</a>
        <a class="pz-footer-ghost" href="{{ url('pricing') }}">See pricing</a>
      </div>
    </div>

    <div class="pz-footer-top">
      <div class="pz-footer-brand">@if ($mark)<img src="{{ $mark }}" alt="{{ \App\Support\Brand::name() }}" class="pz-logo">@else<span class="pz-wordmark">{{ \App\Support\Brand::name() }}</span>@endif
        @if ($t = \App\Support\Brand::footerText())<p>{{ $t }}</p>@endif
        @if ($email)<p class="pz-footer-mail">Questions? <a href="mailto:{{ $email }}">{{ $email }}</a></p>@endif
        @include('partials.social-icons')
      </div>
      <ol class="pz-footer-steps" aria-label="How it works">
        @foreach ($content['how'] as $i => [$title, $text])<li><span>{{ $i + 1 }}</span><div><strong>{{ $title }}</strong><small>{{ $text }}</small></div></li>@endforeach
      </ol>
    </div>

    <div class="pz-footer-grid">
      @foreach ($content['footer'] as $title => $links)
        <nav aria-label="{{ $title }}"><div class="pz-foot-title">{{ $title }}</div>@foreach ($links as [$label, $path])<a href="{{ url($path) }}">{{ $label }}</a>@endforeach</nav>
      @endforeach
    </div>

    <dl class="pz-footer-tags">
      <div><dt>Sell on</dt><dd>@foreach (['WhatsApp', 'Instagram', 'Facebook Messenger', 'X'] as $n)<span>{{ $n }}</span>@endforeach</dd></div>
      <div><dt>Get paid with</dt><dd>@foreach (\App\Services\Payments\PaymentService::NAMES as $n)<span>{{ $n }}</span>@endforeach</dd></div>
      <div><dt>Made for</dt><dd>@foreach ($content['audience'] as $n)<span>{{ $n }}</span>@endforeach</dd></div>
    </dl>
    <p class="pz-footer-note">Channels, features and limits depend on your plan. <a href="{{ url('pricing') }}#compare">Compare plans</a></p>

    <div class="pz-footer-bottom">
      <span>&copy; {{ date('Y') }} {{ \App\Support\Brand::name() }}. All rights reserved.</span>
      <button type="button" class="pz-linkbtn" data-cookie-settings>Cookie settings</button>
      <a class="pz-footer-up" href="#main">Back to top</a>
    </div>
  </div>
</footer>
