// Month / year switch and the comparison header that stays on screen.
(function () {
  var d = document;

  function setInterval_(root, value) {
    root.setAttribute('data-interval', value);
    root.querySelectorAll('.sp-switch [data-set-interval], .sp-mini [data-set-interval]').forEach(function (a) {
      if (a.getAttribute('data-set-interval') === value) { a.setAttribute('aria-current', 'true'); } else { a.removeAttribute('aria-current'); }
    });
    root.querySelectorAll('[data-interval-input]').forEach(function (i) { i.value = value; });
    root.querySelectorAll('[data-keep-interval]').forEach(function (a) {
      var u = new URL(a.href); u.searchParams.set('interval', value); a.href = u.toString();
    });
    try { var url = new URL(location.href); url.searchParams.set('interval', value); history.replaceState(null, '', url); } catch (e) {}
  }

  d.querySelectorAll('[data-pricing]').forEach(function (root) {
    root.addEventListener('click', function (e) {
      var a = e.target.closest('[data-set-interval]');
      if (!a || e.ctrlKey || e.metaKey || e.shiftKey) { return; }
      e.preventDefault();
      setInterval_(root, a.getAttribute('data-set-interval'));
    });
  });

  // Local prices. For display only: the amount charged is always the US dollar one kept on the server.
  var zones = {
    NGN: ['Africa/Lagos'], GHS: ['Africa/Accra'], KES: ['Africa/Nairobi'], ZAR: ['Africa/Johannesburg'], GBP: ['Europe/London'],
    INR: ['Asia/Kolkata', 'Asia/Calcutta'], AED: ['Asia/Dubai'],
    CAD: ['America/Toronto', 'America/Montreal', 'America/Vancouver', 'America/Edmonton', 'America/Winnipeg', 'America/Halifax', 'America/St_Johns', 'America/Regina'],
    EUR: ['Europe/Dublin', 'Europe/Paris', 'Europe/Berlin', 'Europe/Madrid', 'Europe/Rome', 'Europe/Amsterdam', 'Europe/Brussels', 'Europe/Vienna', 'Europe/Lisbon', 'Europe/Athens', 'Europe/Helsinki', 'Europe/Luxembourg', 'Europe/Bratislava', 'Europe/Ljubljana', 'Europe/Tallinn', 'Europe/Riga', 'Europe/Vilnius', 'Europe/Malta', 'Europe/Zagreb', 'Europe/Sofia', 'Asia/Nicosia']
  };
  var locales = { NGN: 'en-NG', GHS: 'en-GH', KES: 'en-KE', ZAR: 'en-ZA', GBP: 'en-GB', EUR: 'en-IE', INR: 'en-IN', AED: 'en-AE', CAD: 'en-US', AUD: 'en-US' };

  function fromTimeZone() {
    var tz = '';
    try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}
    if (tz.indexOf('Australia/') === 0) { return 'AUD'; }
    return Object.keys(zones).filter(function (c) { return zones[c].indexOf(tz) > -1; })[0] || 'USD';
  }

  d.querySelectorAll('[data-pricing]').forEach(function (root) {
    var note = root.querySelector('[data-local]');
    if (!note) { return; }
    var currency = note.getAttribute('data-currency') || fromTimeZone(), rates = {};
    try { rates = JSON.parse(note.getAttribute('data-rates')) || {}; } catch (e) {}
    var rate = Number(rates[currency]);
    if (currency === 'USD' || !(rate > 0)) { return; }
    root.querySelectorAll('[data-usd]').forEach(function (el) {
      var value = el.getAttribute('data-usd') / 100 * rate, digits = value >= 100 ? 0 : 2;
      try { el.textContent = new Intl.NumberFormat(locales[currency], { style: 'currency', currency: currency, minimumFractionDigits: digits, maximumFractionDigits: digits }).format(value); } catch (e) {}
    });
    root.querySelectorAll('[data-usd-line]').forEach(function (el) { el.hidden = false; });
    note.querySelector('[data-local-code]').textContent = currency;
    note.hidden = false;
    root.classList.add('is-local');
  });

  // The comparison header sticks just below whatever bar is already fixed at the top of the page.
  function place() {
    var top = 0;
    d.querySelectorAll('.pz-header, .main > .navbar').forEach(function (bar) {
      var pos = getComputedStyle(bar).position;
      if (pos === 'sticky' || pos === 'fixed') { top = Math.max(top, bar.offsetHeight); }
    });
    d.documentElement.style.setProperty('--sp-top', top + 'px');
  }
  place();
  window.addEventListener('resize', place);
  window.addEventListener('load', place);
})();
