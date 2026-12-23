(function () {
  var d = document, root = d.documentElement;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  function $(s, c) { return (c || d).querySelector(s); }
  function $$(s, c) { return Array.prototype.slice.call((c || d).querySelectorAll(s)); }
  var token = (d.querySelector('meta[name=csrf-token]') || {}).content || '';

  // header gets a blurred look when scrolled
  var header = $('#header');
  function onScroll() { if (header) { header.classList.toggle('is-scrolled', window.scrollY > 20); } }
  onScroll(); window.addEventListener('scroll', onScroll, { passive: true });

  // mega menu: opens on hover or click. The panel is a child of the same wrapper as the button,
  // it touches the header (no gap), and it waits a moment before closing, so you can take your time.
  var mega = $('[data-mega-wrap]'), megaBtn = $('[data-mega]'), closeTimer = null;
  function setMega(o) {
    clearTimeout(closeTimer);
    mega.classList.toggle('open', o);
    megaBtn.setAttribute('aria-expanded', o ? 'true' : 'false');
  }
  function closeSoon() { clearTimeout(closeTimer); closeTimer = setTimeout(function () { setMega(false); }, 500); }
  if (mega && megaBtn) {
    var canHover = function () { return window.innerWidth > 980 && window.matchMedia('(hover: hover)').matches; };
    megaBtn.addEventListener('click', function (e) { e.stopPropagation(); setMega(!mega.classList.contains('open')); });
    mega.addEventListener('pointerenter', function (e) { if (e.pointerType !== 'touch' && canHover()) { setMega(true); } });
    mega.addEventListener('pointerleave', function (e) { if (e.pointerType !== 'touch' && canHover()) { closeSoon(); } });
    mega.addEventListener('focusout', function (e) { if (e.relatedTarget && !mega.contains(e.relatedTarget)) { closeSoon(); } });
    d.addEventListener('click', function (e) { if (!mega.contains(e.target)) { setMega(false); } });
    d.addEventListener('keydown', function (e) { if (e.key === 'Escape') { setMega(false); megaBtn.focus(); } });
    // other nav links close it straight away
    $$('.pz-nav > a').forEach(function (a) { a.addEventListener('pointerenter', function () { setMega(false); }); });
  }

  // mobile menu
  var burger = $('[data-burger]'), mob = $('#mobile-menu');
  if (burger && mob) {
    burger.addEventListener('click', function () { var open = mob.hasAttribute('hidden'); mob.toggleAttribute('hidden', !open); burger.setAttribute('aria-expanded', open); d.body.style.overflow = open ? 'hidden' : ''; });
  }

  // theme: light, dark, or follow the device
  $$('[data-theme-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var cur = root.getAttribute('data-theme');
      var sysDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
      var next = (cur || (sysDark ? 'dark' : 'light')) === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      try { localStorage.setItem('pz_theme', next); } catch (e) {}
    });
  });

  // reveal on scroll
  if (!reduce && 'IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } }); }, { threshold: .12 });
    $$('.pz-reveal').forEach(function (el, n) { el.style.setProperty('--i', n % 4); io.observe(el); });
  } else { $$('.pz-reveal').forEach(function (el) { el.classList.add('in'); }); }

  // videos start only when visible
  if ('IntersectionObserver' in window) {
    var vo = new IntersectionObserver(function (es) {
      es.forEach(function (e) {
        var v = e.target;
        if (e.isIntersecting) { if (!v.src && v.dataset.src) { v.src = v.dataset.src; } if (!reduce) { v.autoplay = true; var p = v.play(); if (p && p.catch) { p.catch(function () {}); } } }
        else { v.pause(); }
      });
    }, { threshold: .25 });
    $$('video[data-src]').forEach(function (v) { vo.observe(v); });
  }

  // "What can you do with it?" tabs. Without JavaScript every panel simply shows.
  var tabs = $$('[data-tab]');
  if (tabs.length) {
    var panels = $$('[data-tabpanel]');
    function pick(n, focus) {
      tabs.forEach(function (t, i) { var on = i === n; t.setAttribute('aria-selected', on ? 'true' : 'false'); t.tabIndex = on ? 0 : -1; if (on && focus) { t.focus(); } });
      panels.forEach(function (p, i) { p.hidden = i !== n; p.classList.toggle('is-in', i === n); });
      $$('video[data-src]', panels[n]).forEach(function (v) { if (!v.src) { v.src = v.dataset.src; } if (!reduce) { var pr = v.play(); if (pr && pr.catch) { pr.catch(function () {}); } } });
    }
    tabs.forEach(function (t, i) {
      t.addEventListener('click', function () { pick(i); });
      t.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowRight') { pick((i + 1) % tabs.length, true); } else if (e.key === 'ArrowLeft') { pick((i - 1 + tabs.length) % tabs.length, true); }
      });
    });
    var hash = (location.hash || '').match(/^#panel-(\d+)$/);
    pick(hash ? Math.min(tabs.length - 1, Math.max(0, parseInt(hash[1], 10) - 1)) : 0);
  }

  // hero prompt: idea buttons fill the box, and the example changes by itself until you type
  var ta = $('#hero-prompt');
  if (ta) {
    $$('[data-idea]').forEach(function (b) {
      b.addEventListener('click', function () { ta.value = b.getAttribute('data-idea'); ta.focus(); ta.setSelectionRange(ta.value.length, ta.value.length); });
    });
    var ex = [];
    try { ex = JSON.parse(ta.getAttribute('data-examples') || '[]'); } catch (e) {}
    if (ex.length > 1 && !reduce) {
      var k = 0;
      setInterval(function () { if (!ta.value && d.activeElement !== ta) { k = (k + 1) % ex.length; ta.placeholder = ex[k]; } }, 3200);
    }
  }

  // template carousel: gentle autoplay, pauses on hover and for reduced motion
  var track = $('[data-carousel]');
  if (track) {
    var cards = $$('.pz-card-show', track), i = 0, paused = false;
    function mark() { cards.forEach(function (c, n) { c.classList.toggle('is-active', n === i); }); }
    mark();
    track.addEventListener('mouseenter', function () { paused = true; }); track.addEventListener('mouseleave', function () { paused = false; });
    track.addEventListener('focusin', function () { paused = true; });
    track.addEventListener('touchstart', function () { paused = true; }, { passive: true });
    if (!reduce) {
      setInterval(function () {
        if (paused || !cards.length) { return; }
        i = (i + 1) % cards.length; mark();
        var c = cards[i]; track.scrollTo({ left: c.offsetLeft - (track.clientWidth - c.clientWidth) / 2, behavior: 'smooth' });
      }, 3500);
    }
  }

  // cookie choice
  function send(a, m) {
    fetch('/consent', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token }, credentials: 'same-origin', body: JSON.stringify({ analytics: a, marketing: m }) })
      .then(function () { var b = $('#cookie-banner'); if (b) { b.remove(); } if (m) { window.location.reload(); } });
  }
  function bind(scope) { $$('[data-consent]', scope).forEach(function (b) { b.addEventListener('click', function () { var all = b.dataset.consent === 'all'; send(all, all); }); }); }
  bind(d);
  $$('[data-cookie-settings]').forEach(function (b) {
    b.addEventListener('click', function () {
      if ($('#cookie-banner')) { return; }
      var el = d.createElement('div'); el.className = 'pz-cookie'; el.id = 'cookie-banner'; el.setAttribute('role', 'dialog');
      el.innerHTML = '<p>Choose your cookie settings. Necessary cookies are always on.</p><div class="pz-cookie-actions"><button type="button" class="pz-btn pz-btn-primary" data-consent="all">Accept all</button><button type="button" class="pz-btn pz-btn-ghost" data-consent="none">Reject non-essential</button></div>';
      d.body.appendChild(el); bind(el);
    });
  });
})();
