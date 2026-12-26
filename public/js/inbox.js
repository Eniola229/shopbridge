/* Live shared inbox. All customer text is written with textContent, never as HTML. */
(function () {
  var root = document.getElementById('inbox');
  if (!root) return;
  var d = root.dataset, canReply = d.reply === '1', isLead = d.lead === '1', team = JSON.parse(d.team);
  var token = document.querySelector('meta[name=csrf-token]').content;
  var current = null, detail = null, messages = new Map(), since = null, hasMore = false, loadingOlder = false;
  var limit = 40, attached = null, sendToken = null, socketUp = false, lastList = 0, lastThread = 0, busy = {}, lastTyped = 0, uploading = false;

  function $(id) { return document.getElementById(id); }
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined && text !== null) n.textContent = text; if (tag === 'button') n.type = 'button'; return n; }
  function uuid() { return window.crypto && crypto.randomUUID ? crypto.randomUUID() : Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12); }
  function when(iso) {
    if (!iso) return '';
    var t = new Date(iso);
    return t.toDateString() === new Date().toDateString() ? t.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : t.toLocaleDateString([], { day: 'numeric', month: 'short' });
  }

  function request(url, body) {
    var options = { credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (body !== undefined) {
      options.method = 'POST';
      options.headers['Content-Type'] = 'application/json';
      options.headers['X-CSRF-TOKEN'] = token;
      options.body = JSON.stringify(body);
    }
    return fetch(url, options).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        $('ib-offline').hidden = true;
        if (!r.ok) throw new Error(j.message || 'Something went wrong. Refresh the page.');
        return j;
      });
    }, function () { $('ib-offline').hidden = false; throw new Error('You appear to be offline.'); });
  }
  function fail(e) { var box = $('ib-error'); if (box) box.textContent = e.message; }

  /* Channel marks and avatars */
  var channel = '';
  var marks = {
    whatsapp: 'M6.6 10.8a15 15 0 0 0 6.6 6.6l2.2-2.2c.3-.3.7-.4 1-.2 1.1.4 2.3.6 3.6.6.6 0 1 .4 1 1V20c0 .6-.4 1-1 1A17 17 0 0 1 3 4c0-.6.4-1 1-1h3.5c.6 0 1 .4 1 1 0 1.3.2 2.5.6 3.6.1.3 0 .7-.2 1z',
    instagram: 'M7 2h10a5 5 0 0 1 5 5v10a5 5 0 0 1-5 5H7a5 5 0 0 1-5-5V7a5 5 0 0 1 5-5zm5 5.5a4.5 4.5 0 1 0 0 9 4.5 4.5 0 0 0 0-9z',
    messenger: 'M12 2C6.4 2 2 6.1 2 11.7c0 2.9 1.2 5.4 3.1 7.1V22l3-1.6c1.2.3 2.5.5 3.9.5 5.6 0 10-4.1 10-9.7S17.6 2 12 2zm1 12.8-2.5-2.7-4.9 2.7L11 9l2.6 2.7L18.4 9z',
    x: 'M17.5 3h3.3l-7.2 8.2L22 21h-6.6l-5.2-6.3L4.4 21H1.1l7.7-8.8L1 3h6.8l4.7 5.8zm-1.2 16h1.8L7 4.9H5.1z'
  };
  function avatar(box, name, label) {
    var key = String(label).toLowerCase().replace('facebook ', '');
    box.textContent = (String(name).replace(/[^\p{L}\p{N}]/gu, '').charAt(0) || '#').toUpperCase();
    if (!marks[key]) return box;
    var badge = el('span', 'ib-badge ' + key);
    badge.title = label;
    badge.innerHTML = '<svg viewBox="0 0 24 24" fill="currentColor" fill-rule="evenodd" aria-hidden="true"><path d="' + marks[key] + '"/></svg>';
    box.append(badge);
    return box;
  }

  /* Conversation list */
  function loadList() {
    if (busy.list) { busy.listAgain = true; return; }
    busy.list = true; lastList = Date.now();
    var q = new URLSearchParams({ filter: $('ib-filter').value, q: $('ib-search').value, limit: limit, channel: channel });
    request(d.list + '?' + q).then(function (j) {
      var rows = $('ib-rows'), focused = document.activeElement && document.activeElement.dataset.id;
      rows.textContent = '';
      var chip = document.querySelector('#ib-channels [aria-pressed=true]');
      if (!j.items.length) rows.append(el('p', 'p-3 ib-small', channel ? 'No ' + chip.textContent + ' conversations found.' : 'No conversations found.'));
      j.items.forEach(function (c) {
        var b = el('button', 'ib-row' + (c.id === current ? ' active' : '') + (c.unread ? ' unread' : ''));
        b.dataset.id = c.id;
        var info = el('div', 'ib-info'), top = el('div', 'ib-line'), mid = el('div', 'ib-line');
        top.append(el('strong', 'text-truncate', c.name), el('span', 'ib-small flex-shrink-0', when(c.at)));
        mid.append(el('span', 'ib-preview text-truncate', c.preview || ''));
        if (c.unread) mid.append(el('span', 'ib-count', String(c.unread)));
        info.append(top, mid, el('div', 'ib-small text-truncate', c.channel + ' · ' + (c.assignee || 'Unassigned') + (c.mode === 'human' ? ' · Team replying' : '')));
        b.append(avatar(el('span', 'ib-av'), c.name, c.channel), info);
        b.onclick = function () { open(c.id); };
        rows.append(b);
        if (c.id === focused) b.focus();
      });
      $('ib-more').hidden = !j.more;
      document.title = (j.unread ? '(' + j.unread + ') ' : '') + document.title.replace(/^\(\d+\) /, '');
    }).catch(fail).finally(function () { busy.list = false; if (busy.listAgain) { busy.listAgain = false; loadList(); } });
  }

  /* Thread */
  function open(id) {
    current = id; detail = null; messages = new Map(); since = null; hasMore = false; loadingOlder = false; attached = null; sendToken = null;
    root.querySelector('.ib').classList.add('open');
    $('ib-empty').hidden = true; $('ib-open').hidden = false;
    $('ib-messages').textContent = '';
    if (canReply) { $('ib-text').value = ''; $('ib-error').textContent = ''; showAttached(); }
    if ($('ib-found')) { $('ib-found').textContent = ''; $('ib-find').value = ''; }
    closeTemplates();
    loadThread();
    loadList();
  }

  /* WhatsApp templates */
  var templates = [], templateToken = null;
  function closeTemplates() {
    if (!$('ib-tpl')) return;
    $('ib-tpl').hidden = true; $('ib-tpl-bar').hidden = true; templates = []; templateToken = null;
    $('ib-tpl-open').setAttribute('aria-expanded', 'false');
  }
  function chosenTemplate() { return templates[$('ib-tpl-list').value]; }
  function showTemplate() {
    var t = chosenTemplate(), fields = $('ib-tpl-fields');
    fields.textContent = ''; templateToken = null; $('ib-tpl-error').textContent = '';
    $('ib-tpl-preview').hidden = !t; $('ib-tpl-send').disabled = !t || !t.supported;
    if (!t) return;
    $('ib-tpl-preview').textContent = t.preview || t.name;
    if (!t.supported) { $('ib-tpl-error').textContent = 'This kind of template cannot be sent from the inbox.'; return; }
    t.fields.forEach(function (f) {
      var input = el('input', 'form-control form-control-sm mb-2');
      input.dataset.key = f.key; input.placeholder = f.label; input.setAttribute('aria-label', f.label);
      input.oninput = function () { templateToken = null; };
      fields.append(input);
    });
  }
  if (canReply) {
    $('ib-tpl-list').onchange = showTemplate;
    $('ib-tpl-open').onclick = function () {
      var panel = $('ib-tpl'), id = current;
      panel.hidden = !panel.hidden;
      this.setAttribute('aria-expanded', String(!panel.hidden));
      if (panel.hidden) return;
      var list = $('ib-tpl-list');
      list.textContent = ''; list.append(el('option', '', 'Loading templates')); templates = []; showTemplate();
      request(d.base + '/' + id + '/templates').then(function (j) {
        if (id !== current) return;
        templates = j.items; list.textContent = '';
        var first = el('option', '', templates.length ? 'Choose a template' : 'No approved templates. Create one in WhatsApp Manager.');
        first.value = ''; list.append(first);
        templates.forEach(function (t, i) { var o = el('option', '', t.name + ' (' + t.language + ')'); o.value = i; list.append(o); });
      }).catch(function (e) { list.textContent = ''; $('ib-tpl-error').textContent = e.message; });
    };
    $('ib-tpl-send').onclick = function () {
      var t = chosenTemplate(), id = current, button = this, values = {};
      if (!t) return;
      $('ib-tpl-fields').querySelectorAll('input').forEach(function (i) { values[i.dataset.key] = i.value; });
      button.disabled = true; $('ib-tpl-error').textContent = '';
      templateToken = templateToken || uuid(); // pressing again after a lost reply cannot send twice
      request(d.base + '/' + id + '/template', { name: t.name, language: t.language, values: values, token: templateToken }).then(function () {
        if (id !== current) return;
        closeTemplates(); loadThread(); loadList();
      }).catch(function (e) { $('ib-tpl-error').textContent = e.message; }).finally(function () { button.disabled = false; });
    };
  }

  function loadThread() {
    if (!current) return;
    var id = current, first = since === null;
    if (busy.thread === id) { busy.threadAgain = true; return; }
    busy.thread = id; lastThread = Date.now();
    request(d.base + '/' + id + '/messages' + (first ? '' : '?since=' + since)).then(function (j) {
      if (id !== current) return;
      var box = $('ib-scroll'), atEnd = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
      var unseen = j.messages.some(function (m) { return m.direction === 'in' && !messages.has(m.id); });
      j.messages.forEach(put);
      since = j.now;
      if (first) hasMore = j.more;
      detail = j.conversation;
      details();
      if (first || atEnd) box.scrollTop = box.scrollHeight;
      if ((first || unseen) && detail.unread && canReply && !document.hidden) request(d.base + '/' + id + '/read', {}).then(loadList).catch(fail);
    }).catch(fail).finally(function () {
      if (busy.thread === id) busy.thread = null;
      if (busy.threadAgain) { busy.threadAgain = false; loadThread(); }
    });
  }

  function older() {
    if (!hasMore || loadingOlder || !current) return;
    var id = current, firstNode = $('ib-messages').firstElementChild;
    if (!firstNode) return;
    loadingOlder = true; $('ib-older').hidden = false;
    request(d.base + '/' + id + '/messages?before=' + firstNode.dataset.id).then(function (j) {
      if (id !== current) return;
      var box = $('ib-scroll'), from = box.scrollHeight - box.scrollTop;
      j.messages.forEach(put);
      hasMore = j.more;
      box.scrollTop = box.scrollHeight - from;
    }).catch(fail).finally(function () { loadingOlder = false; $('ib-older').hidden = true; });
  }

  // Adds or updates one message by its ID, so a reconnect never shows it twice.
  function put(m) {
    var list = $('ib-messages'), old = messages.get(m.id);
    if (m.ref) messages.forEach(function (o, id) { if (id !== m.id && o.data.ref === m.ref) { o.node.remove(); messages.delete(id); } });
    var signature = JSON.stringify(m);
    if (old && old.signature === signature) return;
    var node = draw(m);
    if (old) old.node.replaceWith(node);
    else {
      var next = Array.from(list.children).find(function (c) { return c.dataset.order > node.dataset.order; });
      list.insertBefore(node, next || null);
    }
    messages.set(m.id, { node: node, data: m, signature: signature });
  }

  function draw(m) {
    var n = el('div', 'ib-msg ' + (m.type === 'system' ? 'system' : m.direction));
    n.dataset.id = m.id; n.dataset.order = m.at + m.id;
    var bubble = el('div', 'ib-bubble');
    n.append(bubble);
    if (m.media && m.type === 'image') { var a = el('a'), img = el('img'); a.href = m.media; a.target = '_blank'; a.rel = 'noopener'; img.src = m.media; img.alt = m.name || 'Picture'; img.loading = 'lazy'; a.append(img); bubble.append(a); }
    else if (m.media && (m.type === 'video' || m.type === 'audio')) { var v = el(m.type); v.controls = true; v.preload = 'none'; v.src = m.media; bubble.append(v); }
    else if (m.media) { var f = el('a', 'd-block', m.name || 'Download file'); f.href = m.media; f.target = '_blank'; f.rel = 'noopener'; bubble.append(f); }
    else if (m.type !== 'text' && m.type !== 'system') bubble.append(el('em', 'd-block', m.direction === 'in' ? 'Attachment' + (m.error ? '' : ' is being saved') : 'Attachment'));
    if (m.body) bubble.append(el('span', '', m.body));
    if (m.type === 'system') { n.append(el('div', 'ib-meta', when(m.at))); return n; }
    var who = m.sender === 'assistant' ? 'Assistant' : (m.sender === 'user' ? (m.by || 'Sent from the channel app') : '');
    var state = m.direction === 'out' ? { queued: 'Sending', sent: 'Sent', delivered: 'Delivered', read: 'Read', failed: 'Not sent' }[m.status] : '';
    n.append(el('div', 'ib-meta', [who, when(m.at), state].filter(Boolean).join(' · ')));
    if (m.error) n.append(el('div', 'small text-danger', m.error));
    if (m.status === 'failed' && canReply) {
      var retry = el('button', 'btn btn-sm btn-outline-danger', 'Retry');
      retry.onclick = function () { retry.disabled = true; request(d.base + '/messages/' + m.id + '/retry', {}).then(loadThread).catch(function (e) { retry.disabled = false; fail(e); }); };
      n.append(retry);
    }
    return n;
  }

  function details() {
    $('ib-name').textContent = detail.name;
    avatar($('ib-avatar'), detail.name, detail.channel);
    $('ib-sub').textContent = [detail.channel, detail.phone, detail.assignee ? 'Assigned to ' + detail.assignee : 'Unassigned'].filter(Boolean).join(' · ');
    $('ib-typing').textContent = detail.typing.length ? detail.typing.join(', ') + ' is writing' : '';
    $('ib-closed').textContent = detail.blocked || 'The reply window has closed. ' + (detail.channel === 'WhatsApp' && canReply ? 'Send an approved template, or wait for the customer to write.' : 'You can write again after the customer sends a message.');
    if ($('ib-tpl-bar')) $('ib-tpl-bar').hidden = detail.channel !== 'WhatsApp' || !!detail.blocked;
    $('ib-closed').hidden = !detail.closed;
    if (canReply) {
      $('ib-send').disabled = detail.closed || uploading;
      $('ib-takeover').textContent = detail.mode === 'auto' ? 'Take over' : 'Hand back to the assistant';
    }
    $('ib-mode').textContent = detail.mode === 'auto' ? 'The assistant may answer (when switched on for this channel).' : 'Your team. The assistant is not replying.';

    var select = $('ib-assign');
    if (document.activeElement !== select) {
      select.textContent = '';
      var none = el('option', '', 'Unassigned'); none.value = ''; select.append(none);
      team.forEach(function (p) {
        if (!isLead && p.id !== d.me && p.id !== detail.assignee_id) return;
        var o = el('option', '', p.name); o.value = p.id; select.append(o);
      });
      select.value = detail.assignee_id || '';
    }

    var box = $('ib-customer'), c = detail.customer;
    box.textContent = '';
    if (c) {
      var link = el('a', '', c.name); link.href = c.url; box.append(link, el('div', '', [c.email, c.phone].filter(Boolean).join(' · ')));
      c.orders.forEach(function (o) { var a = el('a', 'd-block', o.label); a.href = o.url; box.append(a); });
      if (!c.orders.length) box.append(el('div', 'text-body-secondary', 'No orders yet.'));
      if (canReply) { var un = el('button', 'btn btn-sm btn-link p-0', 'Unlink'); un.onclick = function () { act('customer', { unlink: true }); }; box.append(un); }
    } else box.append(el('div', 'text-body-secondary', 'Not linked to a customer.'));
    if ($('ib-link')) $('ib-link').hidden = !!c;

    var bookings = $('ib-bookings');
    bookings.textContent = '';
    detail.bookings.forEach(function (b) { bookings.append(el('div', '', b)); });
    if (!detail.bookings.length) bookings.append(el('div', 'text-body-secondary', 'None yet.'));

    // Fill the booking form once per conversation, without overwriting what is being typed.
    var field = $('ib-bk-conversation');
    if (field && field.value !== detail.id) {
      field.value = detail.id;
      $('ib-bk-name').value = c ? c.name : detail.name;
      $('ib-bk-email').value = c && c.email || '';
      $('ib-bk-phone').value = c && c.phone || detail.phone || '';
    }
  }

  function act(action, body) {
    request(d.base + '/' + current + '/' + action, body).then(function () { loadThread(); loadList(); }).catch(function (e) { alert(e.message); });
  }

  /* Composer */
  function showAttached() {
    var box = $('ib-attached');
    box.hidden = !attached;
    box.querySelector('span').textContent = attached ? 'Attached: ' + attached.label : '';
  }

  if (canReply) {
    $('ib-form').addEventListener('submit', function (e) {
      e.preventDefault();
      var text = $('ib-text').value.trim(), id = current;
      if (!current || busy.send || uploading || (!text && !attached)) return;
      busy.send = true; $('ib-send').disabled = true; $('ib-error').textContent = '';
      sendToken = sendToken || uuid(); // kept until it succeeds, so pressing again cannot send twice
      request(d.base + '/' + id + '/messages', { text: text, key: attached ? attached.key : null, token: sendToken }).then(function () {
        if (id !== current) return;
        $('ib-text').value = ''; $('ib-text').style.height = ''; attached = null; sendToken = null; showAttached();
        loadThread(); loadList();
      }).catch(fail).finally(function () { busy.send = false; $('ib-send').disabled = detail && detail.closed; });
    });
    $('ib-text').addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); $('ib-form').requestSubmit(); } });
    $('ib-text').addEventListener('input', function () {
      this.style.height = '40px'; this.style.height = Math.min(132, this.scrollHeight) + 'px';
      sendToken = null;
      if (current && Date.now() - lastTyped > 4000) { lastTyped = Date.now(); request(d.base + '/' + current + '/typing', {}).catch(function () {}); }
    });

    var file = $('ib-file');
    if (file) file.addEventListener('change', function () {
      var chosen = file.files[0], id = current;
      if (!chosen) return;
      file.value = '';
      $('ib-error').textContent = 'Uploading';
      uploading = true; $('ib-send').disabled = true;
      window.sbUpload(chosen, { presign: d.presign, complete: d.complete }, 'chat').then(function (r) {
        if (id !== current) return;
        attached = { key: r.key, label: chosen.name.indexOf('asset-') === 0 ? 'file from your assets' : chosen.name };
        sendToken = null; $('ib-error').textContent = ''; showAttached();
      }).catch(fail).finally(function () { uploading = false; $('ib-send').disabled = detail && detail.closed; });
    });
    $('ib-attached').querySelector('button').onclick = function () { attached = null; sendToken = null; showAttached(); };

    var panel = $('ib-emojis');
    '😀 😁 😂 🤣 😊 😍 😘 😎 🤔 😅 😉 🙂 🙃 😴 😢 😭 😡 🥳 🤝 🙏 👍 👎 👏 🙌 💪 👋 ❤️ 🔥 ✨ 🎉 🎁 🛍️ 📦 🚚 💳 💰 📅 ⏰ 📍 ✅ ❌ ⭐'.split(' ').forEach(function (symbol) {
      var b = el('button', '', symbol);
      b.onclick = function () {
        var t = $('ib-text');
        t.setRangeText(symbol, t.selectionStart, t.selectionEnd, 'end');
        sendToken = null; t.focus();
      };
      panel.append(b);
    });
    $('ib-emoji').onclick = function () { panel.hidden = !panel.hidden; this.setAttribute('aria-expanded', String(!panel.hidden)); };
    $('ib-takeover').onclick = function () { act('mode', { mode: detail.mode === 'auto' ? 'human' : 'auto' }); };
    $('ib-assign').onchange = function () { act('assign', { user_id: this.value || null }); this.blur(); };
    $('ib-create').onclick = function () { this.disabled = true; var b = this; act('customer', { create: true }); setTimeout(function () { b.disabled = false; }, 2000); };
    var findTimer;
    $('ib-find').oninput = function () {
      var q = this.value.trim();
      clearTimeout(findTimer);
      findTimer = setTimeout(function () {
        if (q.length < 2) { $('ib-found').textContent = ''; return; }
        request(d.customers + '?' + new URLSearchParams({ q: q })).then(function (rows) {
          $('ib-found').textContent = '';
          rows.forEach(function (c) {
            var b = el('button', 'btn btn-sm btn-outline-secondary d-block w-100 mb-1 text-start', [c.name, c.phone || c.email].filter(Boolean).join(' · '));
            b.onclick = function () { $('ib-found').textContent = ''; act('customer', { customer_id: c.id }); };
            $('ib-found').append(b);
          });
          if (!rows.length) $('ib-found').append(el('p', 'small', 'No match.'));
        }).catch(fail);
      }, 300);
    };
  }

  /* Controls */
  var searchTimer;
  $('ib-search').oninput = function () { clearTimeout(searchTimer); searchTimer = setTimeout(loadList, 300); };
  $('ib-filter').onchange = loadList;
  $('ib-channels').onclick = function (e) {
    var chip = e.target.closest('button');
    if (!chip) return;
    channel = chip.dataset.channel; limit = 40;
    this.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', String(b === chip)); });
    if (busy.list) busy.listAgain = true; else loadList();
  };
  $('ib-more').onclick = function () { limit = Math.min(500, limit + 40); loadList(); };
  $('ib-scroll').addEventListener('scroll', function () { if (this.scrollTop < 60) older(); });
  $('ib-back').onclick = function () { root.querySelector('.ib').classList.remove('open'); $('ib-side').hidden = true; current = null; };
  $('ib-details').onclick = function () { $('ib-side').hidden = !$('ib-side').hidden; this.setAttribute('aria-expanded', String(!$('ib-side').hidden)); };

  /* Live updates: a WebSocket says "something changed"; short polling covers for it when it is down. */
  function refresh() { loadList(); loadThread(); }
  var delay = 1000;
  function connect() {
    var ws = new WebSocket(d.ws), ping;
    ws.onmessage = function (event) {
      var m;
      try { m = JSON.parse(event.data); } catch (e) { return; }
      if (m.event === 'pusher:connection_established') {
        var socket = JSON.parse(m.data).socket_id;
        request(d.auth, { socket_id: socket, channel_name: d.channel }).then(function (j) {
          ws.send(JSON.stringify({ event: 'pusher:subscribe', data: { channel: d.channel, auth: j.auth } }));
        }).catch(function () { ws.close(); });
        ping = setInterval(function () { if (ws.readyState === 1) ws.send(JSON.stringify({ event: 'pusher:ping', data: {} })); }, 60000);
      } else if (m.event === 'pusher_internal:subscription_succeeded') { socketUp = true; delay = 1000; refresh(); }
      else if (m.event === 'pusher:ping') ws.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
      else if (m.event === 'changed') refresh();
    };
    ws.onclose = function () { socketUp = false; clearInterval(ping); setTimeout(connect, delay); delay = Math.min(30000, delay * 2); };
  }
  if (d.ws && window.WebSocket) connect();

  setInterval(function () {
    if (document.hidden) return;
    var now = Date.now();
    if (now - lastThread >= (socketUp ? 15000 : 3000)) loadThread();
    if (now - lastList >= (socketUp ? 20000 : 6000)) loadList();
  }, 1000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
  window.addEventListener('online', refresh);

  loadList();
  if (d.open) open(d.open);
})();
