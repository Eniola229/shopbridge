@php
  $menu = $c['menu'] ?? (require resource_path('content/marketing.php'))['menu'];
  // one small icon per menu link, picked by its path
  $ico = ['features' => 'layers', 'features/ai-sales-agent' => 'bot', 'features/inbox' => 'inbox', 'features/store' => 'store', 'features/payments' => 'credit-card',
          'features/ai-studio' => 'megaphone', 'features/ai-setup' => 'wand-sparkles', 'pricing' => 'tag', 'help' => 'circle-help', 'contact' => 'mail'];
@endphp
<header class="pz-header" id="header">
  <div class="pz-pill">
    <a class="pz-logo-link" href="{{ route('home') }}" aria-label="{{ \App\Support\Brand::name() }} home"><x-brand /></a>
    <span class="pz-divider" aria-hidden="true"></span>
    <nav class="pz-nav" aria-label="Main">
      <div class="pz-has-mega" data-mega-wrap>
        <button type="button" class="pz-nav-link" aria-expanded="false" aria-controls="mega" data-mega>What you can do <x-icon name="chevron-down" /></button>
        <div class="pz-mega" id="mega" role="region" aria-label="Product menu">
          <div class="pz-mega-inner">
          @foreach ($menu as $title => $items)
            <div class="pz-mega-col"><div class="pz-mega-title">{{ $title }}</div>
              @foreach ($items as [$label, $path, $desc])
                <a href="{{ url($path) }}"><span class="pz-mega-ico"><x-icon :name="$ico[$path] ?? 'sparkles'" /></span><span class="pz-mega-txt"><strong>{{ $label }}</strong><span>{{ $desc }}</span></span></a>
              @endforeach
            </div>
          @endforeach
          <aside class="pz-mega-promo"><strong>Not sure where to start?</strong><span>Create your account and add your first product.</span><a class="pz-btn pz-btn-primary" href="{{ route('register') }}">Get started <x-icon name="arrow-right" /></a><x-mascot :size="84" mood="wave" /></aside>
          </div>
        </div>
      </div>
      <a class="pz-nav-link" href="{{ route('features') }}">Features</a>
      <a class="pz-nav-link" href="{{ route('pricing') }}">Pricing</a>
      <a class="pz-nav-link" href="{{ route('help') }}">Help</a>
    </nav>
    <div class="pz-actions">
      <button type="button" class="pz-icon-btn" data-theme-toggle aria-label="Switch light or dark theme"><x-icon name="sun-moon" /></button>
      @auth('web')
        <a class="pz-btn pz-btn-primary" href="{{ route('app.dashboard') }}">Go to my dashboard</a>
      @else
        <a class="pz-btn pz-btn-ghost pz-hide-sm" href="{{ route('login') }}">Log in</a>
        <a class="pz-btn pz-btn-primary" href="{{ route('register') }}">Get started <x-icon name="arrow-right" /></a>
      @endauth
      <button type="button" class="pz-icon-btn pz-burger" aria-label="Open menu" aria-expanded="false" aria-controls="mobile-menu" data-burger><x-icon name="ellipsis" /></button>
    </div>
  </div>
  <div class="pz-mobile" id="mobile-menu" hidden>
    @foreach ($menu as $title => $items)<div class="pz-mobile-group"><div class="pz-mega-title">{{ $title }}</div>@foreach ($items as [$label, $path])<a href="{{ url($path) }}">{{ $label }}</a>@endforeach</div>@endforeach
    <div class="pz-mobile-group"><a href="{{ route('contact') }}">Contact</a>@guest('web')<a href="{{ route('login') }}">Log in</a><a class="pz-btn pz-btn-primary" href="{{ route('register') }}">Get started</a>@endguest</div>
  </div>
</header>
