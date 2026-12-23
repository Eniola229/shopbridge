/*
 * Pagezo delight layer (plain JS, no build step).
 * Pip's eyes, friendly forms, count-up numbers, confetti and the helper bubbles.
 * Nothing here changes how a page works. If this file fails to load, every page still works.
 */
(function () {
  'use strict';
  var d = document;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  function $(s, c) { return (c || d).querySelector(s); }
  function $$(s, c) { return Array.prototype.slice.call((c || d).querySelectorAll(s)); }
  function store(k, v) { try { if (v === undefined) { return sessionStorage.getItem(k); } sessionStorage.setItem(k, v); } catch (e) {} return null; }

  /* ---------- Pip's eyes follow the pointer ---------- */
  var pips = $$('[data-pz-mascot]'), tick = false, mx = 0, my = 0;
  function look() {
    tick = false;
    pips.forEach(function (svg) {
      var r = svg.getBoundingClientRect();
      if (!r.width || r.bottom < 0 || r.top > window.innerHeight) { return; }
      var dx = mx - (r.left + r.width / 2), dy = my - (r.top + r.height * .5);
      var len = Math.sqrt(dx * dx + dy * dy) || 1, m = Math.min(3.6, len / 60);
      svg.style.setProperty('--px', (dx / len * m).toFixed(2) + 'px');
      svg.style.setProperty('--py', (dy / len * m).toFixed(2) + 'px');
    });
  }
  if (pips.length && !reduce) {
    d.addEventListener('pointermove', function (e) { mx = e.clientX; my = e.clientY; if (!tick) { tick = true; requestAnimationFrame(look); } }, { passive: true });
  }

  /* ---------- Confetti (small, short, and only for good news) ---------- */
  window.pzConfetti = function (x, y) {
    if (reduce) { return; }
    var box = d.createElement('div'); box.className = 'pz-confetti';
    box.style.left = (x == null ? window.innerWidth / 2 : x) + 'px'; box.style.top = (y == null ? window.innerHeight / 3 : y) + 'px';
    var colors = ['#FF6B5B', '#FFC93C', '#4B56C9', '#33C7FF', '#3DDC97', '#F0A8FF'];
    for (var i = 0; i < 34; i++) {
      var p = d.createElement('i'), a = Math.random() * Math.PI * 2, v = 90 + Math.random() * 170;
      p.style.background = colors[i % colors.length];
      p.style.setProperty('--dx', Math.cos(a) * v + 'px');
      p.style.setProperty('--dy', Math.sin(a) * v + 140 * Math.random() + 'px');
      p.style.setProperty('--rot', (Math.random() * 720 - 360) + 'deg');
      p.style.animationDelay = (Math.random() * .12) + 's';
      box.appendChild(p);
    }
    d.body.appendChild(box); setTimeout(function () { box.remove(); }, 1700);
  };
  $$('[data-pz-confetti]').forEach(function (el) {
    var key = 'pz_cf_' + (el.getAttribute('data-pz-confetti') || 'x');
    if (store(key)) { return; }
    if ('IntersectionObserver' in window) {
      var o = new IntersectionObserver(function (es) { if (es[0].isIntersecting) { o.disconnect(); store(key, '1'); var r = el.getBoundingClientRect(); window.pzConfetti(r.left + 80, r.top + 30); } }, { threshold: .5 });
      o.observe(el);
    }
  });

  /* ---------- Numbers that count up ---------- */
  $$('[data-countup]').forEach(function (el) {
    var raw = el.textContent.trim(), n = parseInt(raw.replace(/[^0-9]/g, ''), 10);
    if (reduce || isNaN(n) || n === 0 || n > 1e7) { return; }
    var go = function () {
      var t0 = null, dur = 900;
      function step(t) { if (!t0) { t0 = t; } var p = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(1 - p, 3); el.textContent = Math.round(n * e).toLocaleString('en-US'); if (p < 1) { requestAnimationFrame(step); } else { el.textContent = raw; } }
      el.textContent = '0'; requestAnimationFrame(step);
    };
    if ('IntersectionObserver' in window) { var o = new IntersectionObserver(function (es) { if (es[0].isIntersecting) { o.disconnect(); go(); } }, { threshold: .4 }); o.observe(el); }
  });

  /* ---------- Time of day greeting ---------- */
  $$('[data-pz-greet]').forEach(function (el) {
    var h = new Date().getHours(), g = h < 5 ? 'Hello' : h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : h < 22 ? 'Good evening' : 'Hello';
    el.textContent = g;
  });

  /* ---------- Log in / sign up pages ---------- */
  var auth = $('.pz-auth');
  if (auth) {
    var pip = $('.pz-hello .pz-mascot', auth), say = $('[data-pz-say]', auth), form = $('.pz-box form', auth);
    var home = say ? say.textContent : '';
    function talk(t) { if (say && t) { say.textContent = t; say.style.animation = 'none'; void say.offsetWidth; say.style.animation = ''; } }

    // Show / hide password, and Pip covers his eyes while you type one
    $$('input[type=password]', auth).forEach(function (inp) {
      var wrap = d.createElement('div'); wrap.className = 'pz-pw'; inp.parentNode.insertBefore(wrap, inp); wrap.appendChild(inp);
      var b = d.createElement('button'); b.type = 'button'; b.className = 'pz-pw-btn'; b.setAttribute('aria-label', 'Show password'); b.textContent = 'Show';
      wrap.appendChild(b);
      b.addEventListener('click', function () {
        var show = inp.type === 'password'; inp.type = show ? 'text' : 'password'; b.textContent = show ? 'Hide' : 'Show';
        b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        if (pip) { pip.classList.toggle('is-peek', !show && d.activeElement === inp); }
        if (show) { talk('Okay, I am not looking. Promise.'); }
      });
      inp.addEventListener('focus', function () { if (pip && inp.type === 'password') { pip.classList.add('is-peek'); talk('I will not peek. Type your password.'); } });
      inp.addEventListener('blur', function () { if (pip) { pip.classList.remove('is-peek'); } talk(home); });
    });
    $$('input:not([type=password]):not([type=checkbox]):not([type=hidden])', auth).forEach(function (inp) {
      inp.addEventListener('focus', function () { if (pip) { pip.classList.remove('is-peek'); } });
    });

    // Password strength (sign up and reset only): friendly, and the same rules the server checks
    $$('input[autocomplete=new-password]', auth).forEach(function (inp) {
      if (inp.name !== 'password') { return; }
      var meter = d.createElement('div'); meter.className = 'pz-meter'; meter.innerHTML = '<span></span><span></span><span></span><span></span><em></em>';
      var host = inp.closest('.pz-pw') || inp; host.parentNode.insertBefore(meter, host.nextSibling);
      var words = ['Keep going', 'Getting there', 'Almost there', 'Strong. Nice one!'];
      inp.addEventListener('input', function () {
        var v = inp.value, s = 0;
        if (v.length >= 10) { s++; } if (/[a-z]/.test(v) && /[A-Z]/.test(v)) { s++; } if (/\d/.test(v)) { s++; } if (v.length >= 14 || /[^A-Za-z0-9]/.test(v)) { s++; }
        meter.setAttribute('data-s', v ? s : 0);
        $('em', meter).textContent = v ? words[Math.max(0, s - 1)] || words[0] : '';
        if (s === 4 && pip) { pip.classList.add('is-happy'); } else if (pip) { pip.classList.remove('is-happy'); }
      });
    });

    // Sign up: a little progress bar so people see the finish line
    if (form && $('input[name=name]', form) && $('input[name=terms]', form)) {
      var bar = d.createElement('div'); bar.className = 'pz-progress'; bar.innerHTML = '<div><span></span></div><em></em>';
      form.insertBefore(bar, form.firstChild);
      var req = $$('input[name=name],input[name=email],input[name=password],input[name=password_confirmation],input[name=terms]', form);
      var msgs = ['Let us start with your name', 'Nice. Keep going', 'Halfway there', 'Almost done', 'One tick left', 'All set. Press the button!'];
      var upd = function () {
        var n = req.filter(function (i) { return i.type === 'checkbox' ? i.checked : i.value.trim() !== ''; }).length;
        $('span', bar).style.width = (n / req.length * 100) + '%'; $('em', bar).textContent = msgs[n];
        if (n === req.length && pip) { pip.classList.add('is-happy'); }
      };
      form.addEventListener('input', upd); form.addEventListener('change', upd); upd();
    }

    // Press the button: show it is working, and Pip jumps for joy
    $$('form', auth).forEach(function (f) {
      f.addEventListener('submit', function () {
        var btn = $('button[type=submit]', f); if (!btn) { return; }
        setTimeout(function () { btn.classList.add('is-loading'); }, 0);
        if (pip) { pip.classList.add('is-jump', 'is-happy'); }
        talk('On it! One moment...');
      });
    });
    // If the page comes back with a mistake, Pip is kind about it
    if ($('.pz-err, .pz-alert.bad', auth) && pip) { pip.classList.add('pz-m-sad'); talk('Oops. No worries, check the red note and try again.'); }
  }

  /* ---------- Marketing: Pip the helper ---------- */
  var pipBox = $('[data-pz-pip]');
  if (pipBox) {
    var btn = $('.pz-pip-btn', pipBox), panel = $('.pz-pip-panel', pipBox), tip = $('.pz-pip-tip', pipBox);
    function setPanel(o) { panel.hidden = !o; btn.setAttribute('aria-expanded', o ? 'true' : 'false'); if (o && tip) { tip.hidden = true; } }
    btn.addEventListener('click', function (e) { e.stopPropagation(); setPanel(panel.hidden); if (!panel.hidden) { btn.querySelector('svg').classList.add('is-happy'); } });
    d.addEventListener('click', function (e) { if (!pipBox.contains(e.target)) { setPanel(false); } });
    d.addEventListener('keydown', function (e) { if (e.key === 'Escape') { setPanel(false); } });
    if (tip) {
      $('button', tip).addEventListener('click', function () { tip.hidden = true; store('pz_tip', '1'); });
      if (!store('pz_tip')) { setTimeout(function () { if (panel.hidden) { tip.hidden = false; store('pz_tip', '1'); setTimeout(function () { tip.hidden = true; }, 9000); } }, 7000); }
    }
  }

  /* ---------- Dashboard: Pip opens support ---------- */
  var supTip = $('#pz-sup-tip');
  if (supTip) {
    var fab = $('#pz-sup-fab');
    if (fab) { fab.addEventListener('click', function () { supTip.hidden = true; store('pz_sup_tip', '1'); }); }
    d.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('[data-open-support]')) { supTip.hidden = true; } });
    var close = $('button', supTip); if (close) { close.addEventListener('click', function () { supTip.hidden = true; store('pz_sup_tip', '1'); }); }
    if (!store('pz_sup_tip')) {
      setTimeout(function () { var p = $('#pz-sup-panel'); if (p && p.hidden) { supTip.hidden = false; store('pz_sup_tip', '1'); setTimeout(function () { supTip.hidden = true; }, 10000); } }, 6000);
    }
  }
})();
