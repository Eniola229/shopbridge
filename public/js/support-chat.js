/* Shared by the user's support pop-up and the admin chat page: requests, message bubbles, chat forms, uploads. */
window.SupportChat = (function () {
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; if (tag === 'button') n.type = 'button'; return n; }
  function button(text, fn, cls) { var b = el('button', cls, text); b.onclick = fn; return b; }

  function client(base) {
    var token = document.querySelector('meta[name=csrf-token]').content;
    return function (path, data) {
      return fetch(base + path, { method: data ? 'POST' : 'GET', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token }, body: data ? JSON.stringify(data) : undefined })
        .then(function (r) {
          if (r.status === 204) return {};
          return r.json().catch(function () { return {}; }).then(function (j) {
            if (!r.ok) { var e = new Error(j.message || 'Something went wrong.'); e.status = r.status; throw e; }
            return j;
          });
        });
    };
  }

  // Send a picture or video: get a signed link, upload, then post the message.
  function upload(api, ticket, file, extra) {
    if (file.size > 25 * 1048576) return Promise.reject(new Error('Files can be up to 25 MB.'));
    return api('/tickets/' + ticket + '/presign', { type: file.type, size: file.size }).then(function (p) {
      return fetch(p.url, { method: 'PUT', headers: { 'Content-Type': file.type }, body: file }).then(function (r) {
        if (!r.ok) throw new Error('The upload failed.');
        return api('/tickets/' + ticket + '/send', Object.assign({ key: p.key }, extra || {}));
      });
    });
  }

  function when(iso) {
    var d = new Date(iso), mins = Math.floor((Date.now() - d) / 60000);
    if (mins < 1) return 'Just now';
    if (mins < 60) return mins + ' min ago';
    if (d.toDateString() === new Date().toDateString()) return d.toLocaleTimeString([], { timeStyle: 'short' });
    return d.toLocaleDateString([], { day: 'numeric', month: 'short' });
  }

  function mark(item, seen) {
    var tag = item.querySelector('.sp-seen');
    if (!tag) return;
    tag.textContent = seen ? ' · ✓✓ Seen' : ' · ✓ Sent';
    tag.classList.toggle('on', !!seen);
  }

  // opts: agent (true on the admin side), answer(messageId, values) returns a promise.
  function bubble(m, opts) {
    var system = m.sender === 'system', mine = !system && (m.sender === 'agent') === !!opts.agent;
    var item = el('div', 'sp-item' + (mine ? ' sp-mine' : '') + (system ? ' sp-system' : '') + (m.internal ? ' sp-internal' : ''));
    if (system) { item.textContent = m.body; return item; }
    var box = el('div', 'sp-bubble');
    if (m.url) {
      var video = m.mime.indexOf('video') === 0, media = el(video ? 'video' : 'img');
      media.src = m.url; if (video) media.controls = true; else media.alt = 'Attachment';
      box.append(media);
    }
    if (m.body) box.append(el('div', 'sp-words', m.body));
    if (m.form) box.append(card(m, opts));
    if (m.response) box.append(response(m.response));
    var meta = el('small', 'sp-meta'), time = el('span', '', when(m.at));
    time.dataset.at = m.at;
    meta.append((m.name || '') + (m.internal ? ', internal note' : '') + ' · ', time);
    if (m.seen !== null && m.seen !== undefined) meta.append(el('span', 'sp-seen'));
    item.append(box, meta);
    mark(item, m.seen);
    return item;
  }

  // What the chat shows once a form is sent back: a box that opens to the answers.
  function response(r) {
    var box = el('div', 'sp-reply'), head = el('div', 'sp-replyhead'), icon = el('span', 'sp-replyicon'), words = el('div'), list = el('dl');
    icon.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4h6v3H9zM9 5.5H6V20h12V5.5h-3"/><path d="m9 13.5 2 2 4-4"/></svg>';
    words.append(el('strong', '', r.title), el('small', '', 'Response sent'));
    head.append(icon, words);
    r.rows.forEach(function (row) { list.append(el('dt', '', row[0]), el('dd', '', row[1] === null || row[1] === '' ? 'No answer' : String(row[1]))); });
    list.hidden = true;
    var toggle = button('View response', function () {
      list.hidden = !list.hidden; toggle.textContent = list.hidden ? 'View response' : 'Hide response';
      toggle.setAttribute('aria-expanded', !list.hidden);
    }, 'sp-toggle');
    toggle.setAttribute('aria-expanded', 'false');
    box.append(head, list, toggle);
    return box;
  }

  // A form inside the chat. The user fills it, checks, then confirms.
  function card(m, opts) {
    var box = el('div', 'sp-card'), inputs = [];
    box.append(el('strong', '', m.form.title));
    if (m.answered) { box.append(el('em', '', '✓ Completed')); return box; }
    m.form.fields.forEach(function (f, i) {
      var label = el('label', '', f.label + (f.required ? ' *' : ''));
      var input = el(f.type === 'textarea' ? 'textarea' : f.type === 'yesno' ? 'select' : 'input');
      if (f.type === 'yesno') ['', 'Yes', 'No'].forEach(function (v) { input.append(new Option(v || 'Choose', v)); });
      else if (f.type !== 'textarea') input.type = f.type;
      if (f.type === 'number') input.step = 'any';
      input.required = !!f.required; input.disabled = !!opts.agent; inputs.push(input); label.append(input); box.append(label);
    });
    if (opts.agent) box.append(el('em', '', 'Waiting for the user'));
    else {
      var problem = el('div', 'sp-problem'), check = el('div');
      var submit = button('Send', function () {
        var bad = inputs.filter(function (x) { return !x.checkValidity(); })[0];
        if (bad) { bad.reportValidity(); return; }
        problem.textContent = ''; submit.hidden = true; check.hidden = false;
      }, 'sp-primary');
      var back = function () { check.hidden = true; submit.hidden = false; };
      var yes = button('Yes, send', function () {
        yes.disabled = true;
        opts.answer(m.id, inputs.map(function (x) { return x.value; })).catch(function (e) { problem.textContent = e.message; yes.disabled = false; back(); });
      }, 'sp-primary');
      check.hidden = true; check.append(el('p', '', 'Send these answers? You cannot change them after.'), yes, button('Go back', back, 'sp-secondary'));
      box.append(submit, check, problem);
    }
    return box;
  }

  // Keeps the thread in step with the server without redrawing what is already there.
  function thread(node, opts) {
    var seen = {};
    return {
      clear: function () { seen = {}; node.textContent = ''; },
      show: function (messages) {
        var scroller = opts.scroller || node, added = false, near = scroller.scrollHeight - scroller.scrollTop - scroller.clientHeight < 120;
        messages.forEach(function (m) {
          var old = seen[m.id];
          if (old && old.answered === m.answered) { mark(old, m.seen); return; }
          var item = bubble(m, opts); item.answered = m.answered; seen[m.id] = item;
          if (old) old.replaceWith(item); else { node.append(item); added = true; }
        });
        node.querySelectorAll('[data-at]').forEach(function (t) { t.textContent = when(t.dataset.at); });
        if (added && near) scroller.scrollTop = scroller.scrollHeight;
      }
    };
  }

  return { el: el, button: button, client: client, upload: upload, thread: thread, when: when };
})();
