<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>{{ $shop->name }}</title>
<style>
  html,body{height:100%;margin:0}body{display:flex;flex-direction:column;font:15px system-ui,sans-serif;background:#fff;color:#111}
  header{padding:12px 16px;border-bottom:1px solid #ddd;font-weight:600}
  #log{flex:1;overflow-y:auto;padding:12px}
  .m{max-width:82%;margin:0 0 8px;padding:8px 12px;border-radius:14px;background:#f0f0f0;white-space:pre-wrap;overflow-wrap:anywhere}
  .mine{margin-inline-start:auto;background:#111;color:#fff}.mine a{color:#fff}
  small{display:block;padding:0 12px;color:#666}#error{color:#a00}
  form{display:flex;gap:8px;padding:12px}input{flex:1;min-width:0;padding:10px;font:inherit}button{padding:10px 14px;font:inherit}
</style></head>
<body>
<header>{{ $shop->name }}</header>
<div id="log" aria-live="polite"><p class="m">{{ $shop->web_chat_greeting ?: __('Hello, how can we help?') }}</p></div>
<small>{{ __('We use AI to help answer. Do not share card numbers.') }}</small>
<small id="error" role="alert"></small>
<form id="form"><input id="text" maxlength="1000" autocomplete="off" placeholder="{{ __('Type your message') }}" aria-label="{{ __('Type your message') }}" required><button>{{ __('Send') }}</button></form>
<script>
(function () {
  var url = {{ \Illuminate\Support\Js::from(route('chat.messages', $shop->id)) }}, key = 'sb-chat-' + {{ \Illuminate\Support\Js::from($shop->id) }};
  var failed = {{ \Illuminate\Support\Js::from(__('Message not sent. Try again.')) }};
  var log = document.getElementById('log'), input = document.getElementById('text'), error = document.getElementById('error');
  var token = null, shown = {}, pending = null;
  try { token = localStorage.getItem(key); } catch (e) {}
  // Text only; links are built as elements, so a message can never add markup.
  function add(m) {
    if (shown[m.id]) return;
    shown[m.id] = true;
    var p = document.createElement('p');
    p.className = m.mine ? 'm mine' : 'm';
    m.text.split(/(https?:\/\/[^\s]+)/).forEach(function (part, i) {
      if (i % 2) {
        var a = document.createElement('a');
        a.href = part; a.target = '_blank'; a.rel = 'noopener noreferrer'; a.textContent = part;
        p.appendChild(a);
      } else p.appendChild(document.createTextNode(part));
    });
    log.appendChild(p);
    log.scrollTop = log.scrollHeight;
  }
  function headers() {
    var h = { 'Accept': 'application/json', 'Content-Type': 'application/json' };
    if (token) h['X-Chat-Token'] = token;
    return h;
  }
  function poll() {
    if (!token || document.hidden) return;
    fetch(url, { headers: headers(), credentials: 'omit' }).then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) { if (d) d.messages.forEach(add); }).catch(function () {});
  }
  document.getElementById('form').addEventListener('submit', function (e) {
    e.preventDefault();
    var text = input.value.trim(), button = e.target.querySelector('button');
    if (!text || button.disabled) return;
    // The same text retried keeps its id, so it is saved once.
    if (!pending || pending.text !== text) {
      pending = { text: text, id: '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, function (c) { return (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16); }) };
    }
    button.disabled = true; error.textContent = '';
    fetch(url, { method: 'POST', headers: headers(), credentials: 'omit', body: JSON.stringify(pending) })
      .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
      .then(function (d) {
        if (d.token) { token = d.token; try { localStorage.setItem(key, token); } catch (e) {} }
        d.messages.forEach(add); input.value = ''; pending = null;
      })
      .catch(function () { error.textContent = failed; })
      .then(function () { button.disabled = false; input.focus(); });
  });
  poll();
  setInterval(poll, 4000);
})();
</script>
</body></html>
