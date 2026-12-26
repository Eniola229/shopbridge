@php
    $tags = rescue(fn () => \App\Services\Tracking\Tracking::browser());
    $gtagId = $tags && in_array('ga4', $tags['on'], true) ? config('tracking.ga4.measurement_id') : config('tracking.google_ads.id');
    $gaViews = \App\Services\Tracking\Tracking::enabled('ga4', 'page_view');
@endphp
@if ($tags)
<script>
(() => {
  const load = (src) => { const s = document.createElement('script'); s.async = true; s.src = src; document.head.appendChild(s); };
  @if (in_array('meta', $tags['on'], true))
  const f = window.fbq = function () { f.callMethod ? f.callMethod.apply(f, arguments) : f.queue.push(arguments); };
  window._fbq = f; f.push = f; f.loaded = true; f.version = '2.0'; f.queue = [];
  load('https://connect.facebook.net/en_US/fbevents.js');
  fbq('init', @json(config('tracking.meta.pixel_id')));
  @endif
  @if (in_array('tiktok', $tags['on'], true))
  window.TiktokAnalyticsObject = 'ttq';
  const t = window.ttq = window.ttq || [];
  t.methods = ['page', 'track', 'identify', 'instances', 'debug', 'on', 'off', 'once', 'ready', 'alias', 'group', 'enableCookie', 'disableCookie'];
  t.setAndDefer = (o, m) => { o[m] = function () { o.push([m].concat(Array.prototype.slice.call(arguments, 0))); }; };
  t.methods.forEach((m) => t.setAndDefer(t, m));
  t._i = {}; t._i[@json(config('tracking.tiktok.pixel_id'))] = []; t._t = {}; t._t[@json(config('tracking.tiktok.pixel_id'))] = +new Date();
  load('https://analytics.tiktok.com/i18n/pixel/events.js?lib=ttq&sdkid=' + encodeURIComponent(@json(config('tracking.tiktok.pixel_id'))));
  @endif
  @if (in_array('x', $tags['on'], true))
  const x = window.twq = window.twq || function () { x.exe ? x.exe.apply(x, arguments) : x.queue.push(arguments); };
  x.version = '1.1'; x.queue = x.queue || [];
  load('https://static.ads-twitter.com/uwt.js');
  twq('config', @json(config('tracking.x.pixel_id')));
  @endif
  @if (array_intersect(['ga4', 'google_ads'], $tags['on']))
  window.dataLayer = window.dataLayer || [];
  window.gtag = function () { dataLayer.push(arguments); };
  gtag('js', new Date());
  @if (in_array('ga4', $tags['on'], true)) gtag('config', @json(config('tracking.ga4.measurement_id')), { send_page_view: @json($gaViews) }); @endif
  @if (in_array('google_ads', $tags['on'], true)) gtag('config', @json(config('tracking.google_ads.id'))); @endif
  load('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(@json($gtagId)));
  @endif
  for (const [fn, ...args] of @json($tags['calls'])) {
    const [a, b] = fn.split('.');
    b ? window[a][b](...args) : window[a](...args);
  }
})();
</script>
@endif
