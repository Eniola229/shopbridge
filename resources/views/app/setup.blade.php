@php
  [$title, $fields] = $steps[$step]; $keys = array_keys($steps); $at = array_search($step, $keys);
  $last = count($keys) - 1; $percent = round($at / $last * 100); $from = round(max(0, $at - 1) / $last * 100);
  $brand = \App\Support\Brand::name();
  $icons = ['welcome' => 'sparkles', 'business' => 'store', 'branding' => 'image', 'item' => 'package', 'payments' => 'credit-card', 'shipping' => 'send', 'policies' => 'shield-check', 'assistant' => 'bot', 'channels' => 'message-circle', 'finish' => 'rocket'];
  $says = [
    'welcome' => ['I am so happy you are here!', 'Let us build your shop'],
    'business' => ['First, tell me about you.', 'What is your business?'],
    'branding' => ['Time to look good!', 'Give your shop a face'],
    'item' => ['This is the fun part.', 'What are you selling?'],
    'payments' => ['Let us get you paid.', 'Connect your payments'],
    'shipping' => ['Off it goes!', 'How will orders travel?'],
    'policies' => ['Clear rules build trust.', 'Set your promises'],
    'assistant' => ['Teach your helper your style.', 'Meet your assistant'],
    'channels' => ['A peek at what is next.', 'Where your customers chat'],
    'finish' => ['You did it!', 'Your shop is ready to grow'],
  ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Set up your business | {{ $brand }}</title>
<link rel="icon" href="{{ \App\Support\Brand::favicon() ?: 'data:,' }}">
<link rel="stylesheet" href="{{ asset('css/tokens.css') }}?v=2"><link rel="stylesheet" href="{{ asset('css/marketing.css') }}?v=3"><link rel="stylesheet" href="{{ asset('css/pz-delight.css') }}?v=2"><link rel="stylesheet" href="{{ asset('css/choose.css') }}?v=1"><link rel="stylesheet" href="{{ asset('css/setup.css') }}?v=2">
<script>try{var t=localStorage.getItem('pagezo_color_mode')||localStorage.getItem('pz_theme');if(t==='light'||t==='dark'){document.documentElement.setAttribute('data-theme',t)}}catch(e){}</script>
</head>
<body class="su">
<div class="ch-hero">
  <span class="su-float" aria-hidden="true" style="--s:74px;--c:#FFD23F;left:6%;top:120px"><x-icon name="package" /></span>
  <span class="su-float" aria-hidden="true" style="--s:66px;--c:#7CF0B8;right:7%;top:100px;animation-delay:-2s"><x-icon name="store" /></span>
  <span class="su-float" aria-hidden="true" style="--s:56px;--c:#FFB4AB;right:13%;top:230px;animation-delay:-3.5s"><x-icon name="message-circle" /></span>
  <nav class="ch-bar pz-wrap">
    <span class="ch-brand"><x-brand /></span>
    <span class="ch-links">
      @unless ($pending)<a href="{{ route('app.dashboard') }}">Finish later</a>@endunless
      <form method="POST" action="{{ route('logout') }}">@csrf<button><x-icon name="log-out" /> Log out</button></form>
    </span>
  </nav>
  <header class="pz-wrap ch-intro">
    <div class="ch-pip"><x-mascot :size="150" mood="wave" /></div>
    <div class="ch-words">
      <span class="ch-bubble pz-pop">{{ $says[$step][0] }}</span>
      <h1>{{ $says[$step][1] }}</h1>
      <p>Step {{ $at + 1 }} of {{ count($keys) }}</p>
    </div>
  </header>
  <ol class="su-path" aria-label="Setup steps">
    @foreach ($steps as $k => [$label])
      <li><a href="{{ route('app.setup', $k) }}" title="{{ $label }}" aria-label="{{ $label }}{{ in_array($k, $done) ? ', done' : '' }}" class="{{ in_array($k, $done) ? 'done' : '' }}" @if ($k === $step) aria-current="step" @endif><x-icon :name="$icons[$k]" /></a></li>
    @endforeach
  </ol>
</div>

<main class="su-main">
  <div class="su-card">
    <div class="su-bar" role="progressbar" aria-label="Setup progress" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100"><i style="--from:{{ $from }}%;--to:{{ $percent }}%"></i></div>
    @if (session('impersonator'))<form method="POST" action="{{ route('impersonate.stop') }}" class="ch-alert bad">@csrf Viewing as {{ auth('web')->user()?->email }}. Changes are turned off. <button class="su-skip">Stop</button></form>@endif
    @foreach (['status' => '', 'error' => 'bad'] as $key => $tone)@if (session($key))<div class="ch-alert {{ $tone }}" role="alert">{{ session($key) }}</div>@endif @endforeach
    @if ($pending)<div class="ch-alert bad">Your payment is not confirmed yet. You can carry on with setup; paid limits start once it is confirmed.</div>@endif
    @if ($errors->any())<div class="ch-alert bad" role="alert">{{ $errors->first() }}</div>@endif
    <h2>{{ $title }}</h2>
    <form method="POST" action="{{ route('app.setup.save', $step) }}">@csrf
      @if ($step === 'welcome')
        <p>A few short steps get your business ready. You can skip any of them and come back.</p>
        <div class="su-tiles">
          <div class="su-tile"><x-icon name="store" />Tell us about your business</div>
          <div class="su-tile"><x-icon name="package" />Add what you sell</div>
          <div class="su-tile"><x-icon name="rocket" />Start selling</div>
        </div>
      @elseif ($step === 'item')
        <p>Add your first product or booking, then return here.</p>
        <div class="su-tiles"><a class="su-tile" href="{{ route('app.products.create') }}"><x-icon name="package" />Add a product</a><a class="su-tile" href="{{ url('/app/bookable') }}"><x-icon name="calendar" />Add a booking</a></div>
      @elseif (in_array($step, ['payments', 'shipping']))
        <p>Connect your own {{ $step }} account, then return here.</p>
        <div class="su-tiles"><a class="su-tile" href="{{ route('app.connections.index') }}"><x-icon :name="$icons[$step]" />Open accounts</a></div>
      @elseif ($step === 'channels')
        @if (auth('web')->user()->isBusinessOwner())<p>Connect the places where customers message you, and reply from one inbox.</p><p><a class="btn btn-outline-primary" href="{{ route('app.channels.index') }}">Connect channels</a></p>@else<p>The business owner connects channels.</p>@endif
        @include('partials.locked-channels')
      @elseif ($step === 'finish')
        <p>{{ count(array_diff($keys, $done, ['finish'])) ? 'You can finish the remaining steps from your dashboard checklist.' : 'Everything is set up.' }}</p>
      @endif
      @if ($step === 'assistant')
        @include('partials.ai-permissions')
        <p class="small text-body-secondary">Automatic replies switch on when you connect your first channel.</p>
      @endif
      @if ($step === 'branding')
        <div class="su-field"><label for="logo">Logo</label>
          <img id="logo-preview" alt="Logo" class="pz-pop" style="max-height:120px;margin-bottom:10px" @if ($business->logo_key) src="{{ rtrim((string) config('r2.public_url'), '/').'/'.$business->logo_key }}" @else hidden @endif>
          <input type="file" id="logo" accept="image/png,image/jpeg,image/webp"><input type="hidden" name="logo_key" id="logo_key" value="{{ $business->logo_key }}"></div>
      @endif
      @foreach ($fields as $name => [$label, $type, $max])
        <div class="su-field"><label for="f-{{ $name }}">{{ $label }}</label>
          @if ($type === 'textarea')<textarea id="f-{{ $name }}" name="{{ $name }}" rows="3" maxlength="{{ $max }}">{{ old($name, $business->$name) }}</textarea>
          @else<input id="f-{{ $name }}" name="{{ $name }}" maxlength="{{ $max }}" value="{{ old($name, $business->$name) }}">@endif
        </div>
      @endforeach
      <div class="su-actions">
        @if ($at > 0)<a class="pz-btn pz-btn-ghost" href="{{ route('app.setup', $keys[$at - 1]) }}">Back</a>@endif
        @if ($step !== 'finish')<span class="su-go"></span>@endif
        <button class="pz-btn pz-btn-primary pz-btn-lg {{ $step === 'finish' ? 'su-go' : '' }}">{{ $step === 'finish' ? 'Go to dashboard' : ($step === 'welcome' ? 'Let us start' : 'Continue') }} <x-icon name="arrow-right" /></button>
        @if ($step !== 'finish')<button class="su-skip" name="skip" value="1" formnovalidate>Skip for now</button>@endif
      </div>
    </form>
  </div>
  @if ($ai)
  <div class="su-card">
    <label for="ask">Stuck? Ask your AI helper</label>
    <div class="su-ask"><input id="ask" maxlength="500" placeholder="Ask for an explanation or wording"><button type="button" class="pz-btn pz-btn-ghost" id="ask-go">Ask</button></div>
    <p><a href="{{ route('app.setup-chat') }}">Or set things up by chatting with the assistant</a></p>
    <p id="answer" aria-live="polite" style="white-space:pre-line;margin-top:12px"></p><div id="suggestions"></div>
  </div>
  @endif
</main>
@if (in_array($step, ['welcome', 'finish']))
  @for ($i = 0; $i < 24; $i++)<i class="su-confetti" aria-hidden="true" style="left:{{ ($i * 41) % 100 }}%;--d:{{ ($i % 8) * .15 }}s;background:{{ ['#FF6B5B', '#FFD23F', '#22B981', '#FF5D9E'][$i % 4] }}"></i>@endfor
@endif
<script src="{{ asset('js/uploader.js') }}"></script>
<script>
var logo = document.getElementById('logo'), go = document.getElementById('ask-go');
if (logo) logo.addEventListener('change', function () {
  if (!this.files[0]) return;
  window.sbUpload(this.files[0], { presign: @json(route('app.uploads.presign')), complete: @json(route('app.uploads.complete')) }, 'product').then(function (d) {
    document.getElementById('logo_key').value = d.key;
    var img = document.getElementById('logo-preview'); img.src = d.url; img.hidden = false;
  }).catch(function (e) { alert(e.message); });
});
if (go) go.addEventListener('click', function () {
  var q = document.getElementById('ask').value.trim(), out = document.getElementById('answer'), box = document.getElementById('suggestions');
  if (!q) return;
  go.disabled = true; out.textContent = 'Thinking...'; box.textContent = '';
  fetch(@json(route('app.setup.assist', $step)), { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) }, body: JSON.stringify({ question: q }) })
    .then(function (r) { return r.json(); }).then(function (d) {
      out.textContent = d.answer || d.message || '';
      Object.entries(d.fields || {}).forEach(function (pair) {
        var field = document.getElementById('f-' + pair[0]); if (!field) return;
        var text = document.createElement('p'), use = document.createElement('button');
        text.textContent = pair[1]; use.type = 'button'; use.className = 'pz-btn pz-btn-ghost'; use.textContent = 'Use this';
        use.onclick = function () { field.value = pair[1]; };
        box.append(text, use);
      });
    }).catch(function () { out.textContent = 'The assistant is not available right now.'; }).finally(function () { go.disabled = false; });
});
</script>
{{-- The shared asset pop-up. Deferred, so it runs after uploader.js and the code above. --}}
<script src="{{ asset('js/asset-picker.js') }}?v=3" data-url="{{ route('app.assets') }}" defer></script>
<script src="{{ asset('js/pz-delight.js') }}" defer></script>
</body>
</html>
