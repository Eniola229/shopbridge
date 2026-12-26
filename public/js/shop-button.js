(function () {
  var s = document.currentScript;
  if (!s || !/^https?:\/\//.test(s.dataset.shop || '')) return;
  var a = document.createElement('a');
  a.href = s.dataset.shop;
  a.target = '_blank';
  a.rel = 'noopener';
  a.textContent = s.dataset.label || 'Order online';
  a.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:2147483647;padding:12px 20px;border-radius:999px;background:#111;color:#fff;font:600 15px sans-serif;text-decoration:none';
  (document.body || document.documentElement).appendChild(a);
})();
