(function () {
  var s = document.currentScript;
  if (!s || !/^https?:\/\//.test(s.dataset.chat || '')) return;
  var button = document.createElement('button'), frame = null;
  button.type = 'button';
  button.textContent = s.dataset.label || 'Chat with us';
  button.setAttribute('aria-expanded', 'false');
  // Bottom left, so it does not cover the Order button.
  button.style.cssText = 'position:fixed;left:16px;bottom:16px;z-index:2147483647;padding:12px 20px;border:0;border-radius:999px;background:#111;color:#fff;font:600 15px sans-serif;cursor:pointer';
  button.addEventListener('click', function () {
    if (!frame) {
      frame = document.createElement('iframe');
      frame.src = s.dataset.chat;
      frame.title = button.textContent;
      frame.style.cssText = 'position:fixed;left:16px;bottom:72px;z-index:2147483647;width:min(360px,calc(100vw - 32px));height:min(520px,calc(100vh - 100px));border:1px solid #ccc;border-radius:16px;background:#fff;display:none';
      document.body.appendChild(frame);
    }
    var open = frame.style.display === 'none';
    frame.style.display = open ? 'block' : 'none';
    button.setAttribute('aria-expanded', String(open));
  });
  (document.body || document.documentElement).appendChild(button);
})();
