/* The user's support pop-up: Home, Messages, Help and the chat. Checks for new messages every 3 seconds. */
(function () {
  var root = document.getElementById('sp');
  if (!root || !window.SupportChat) return;
  var S = window.SupportChat, el = S.el, button = S.button;
  var api = S.client(root.dataset.base.replace(/\/$/, ''));
  var help_items = null, help_draws = [], topics = JSON.parse(root.dataset.topics || '[]'), team = JSON.parse(root.dataset.team || '[]');
  var open = false, view = 'home', current = null, tickets = [], ticket = null, state = '', run = 0, sending = false, expired = false;

  var paths = {
    home: '<path d="M4 10.5 12 4l8 6.5V19a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 19z"/><path d="M9 15.5c2 1.3 4 1.3 6 0"/>',
    chat: '<path d="M5 4.5h14a1.5 1.5 0 0 1 1.5 1.5v10a1.5 1.5 0 0 1-1.5 1.5h-8L5 21v-3.5A1.5 1.5 0 0 1 3.5 16V6A1.5 1.5 0 0 1 5 4.5z"/><path d="M8 9.5h8M8 13h5"/>',
    help: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.70.3-1 .90-1 1.7"/><path d="M12 17h.01"/>',
    close: '<path d="m6 6 12 12M18 6 6 18"/>', back: '<path d="m14.5 5-7 7 7 7"/>', right: '<path d="m9 5 7 7-7 7"/>', down: '<path d="m5 9 7 7 7-7"/>',
    more: '<path d="M5 12h.01M12 12h.01M19 12h.01" stroke-width="3"/>', send: '<path d="M4 4.5 21 12 4 19.5 6.5 12zM6.5 12H13"/>', up: '<path d="M12 19V5M6 11l6-6 6 6"/>',
    clip: '<path d="m20 11-8.5 8.5a5 5 0 0 1-7-7L13 4a3.3 3.3 0 0 1 4.7 4.7l-8.5 8.5a1.7 1.7 0 0 1-2.4-2.4L14.5 7"/>',
    smile: '<circle cx="12" cy="12" r="9"/><path d="M8.5 14.5c2 2 5 2 7 0M9 9.5h.01M15 9.5h.01"/>', search: '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>'
  };
  // The markup comes only from the fixed list above.
  function icon(name) {
    var s = el('span', 'sp-icon');
    s.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + paths[name] + '</svg>';
    return s;
  }
  function iconButton(name, label, fn, cls) { var b = button('', fn, cls || 'sp-iconbtn'); b.setAttribute('aria-label', label); b.title = label; b.append(icon(name)); return b; }
  function row(title, sub, fn) {
    var b = button('', fn, 'sp-row'), words = el('span', 'sp-rowtext');
    words.append(el('span', 'sp-rowtitle', title)); if (sub) words.append(el('small', '', sub));
    b.append(words, icon('right'));
    return b;
  }

  var panel = el('section', 'sp-panel'); panel.hidden = true; panel.setAttribute('role', 'dialog'); panel.setAttribute('aria-label', 'Support');

  /* Home */
  var home = el('div', 'sp-view sp-scroll sp-home'), hero = el('div', 'sp-hero'), faces = el('div', 'sp-faces');
  (team.length ? team : ['?']).forEach(function (x) { faces.append(el('span', '', x)); });
  var top = el('div', 'sp-herotop'); top.append(faces, iconButton('close', 'Close support', function () { toggle(false); }));
  var hello = el('h2', 'sp-hello');
  hello.append(el('span', '', 'Hi ' + (root.dataset.name || 'there') + ' 👋'), el('span', '', 'How can we help?'));
  hero.append(top, hello);
  var start = button('', function () { openChat(null); }, 'sp-start'); start.append(el('span', '', 'Send us a message'), icon('send'));
  var recent = el('div'), searchCard = el('div', 'sp-box');
  function helpSearch(limit) {
    var wrap = el('div'), field = el('label', 'sp-search'), input = el('input'), results = el('div');
    input.type = 'search'; input.placeholder = 'Search for help'; input.setAttribute('aria-label', 'Search for help');
    field.append(input, icon('search')); wrap.append(field, results);
    function draw() {
      var q = input.value.trim().toLowerCase(); results.textContent = '';
      if (!help_items) { results.append(el('p', 'sp-empty', 'Loading help...')); return; }
      var hits = help_items.filter(function (f) { return !q || (f.title + ' ' + f.summary + ' ' + f.text).indexOf(q) > -1 || f.title.toLowerCase().indexOf(q) > -1; });
      if (!q && limit) hits = hits.slice(0, limit);
      hits.forEach(function (f) { results.append(row(f.title, '', function () { article(f); })); });
      if (!hits.length) results.append(el('p', 'sp-empty', 'No help article matches. Send us a message instead.'));
    }
    input.oninput = draw; help_draws.push(draw); draw();
    return wrap;
  }
  function loadHelp() {
    fetch(root.dataset.base.replace(/\/$/, '') + '/help', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
      .then(function (data) {
        help_items = data.items.map(function (f) {
          var box = document.createElement('template'); box.innerHTML = f.html;
          f.text = box.content.textContent.toLowerCase();
          return f;
        });
        help_draws.forEach(function (d) { d(); });
      })
      .catch(function () { help_items = help_items || []; help_draws.forEach(function (d) { d(); }); });
  }
  searchCard.append(helpSearch(3));
  var cards = el('div', 'sp-cards'); cards.append(start, recent, searchCard);
  home.append(hero, cards);

  /* Page headers for Messages, Help and an article */
  function heading(title, back) {
    var h = el('header', 'sp-head'), left = back ? iconButton('back', 'Back', back) : el('span', 'sp-spacer');
    h.append(left, el('h2', '', title), iconButton('close', 'Close support', function () { toggle(false); }));
    return h;
  }
  var messages = el('div', 'sp-view'), list = el('div', 'sp-scroll'), newBar = el('div', 'sp-newbar');
  newBar.append(button('Send us a message', function () { openChat(null); }, 'sp-primary'));
  messages.append(heading('Messages'), list, newBar);
  var help = el('div', 'sp-view'), helpBody = el('div', 'sp-scroll'); helpBody.append(helpSearch(0)); help.append(heading('Help'), helpBody);
  var reading = el('div', 'sp-view'), articleBody = el('article', 'sp-scroll sp-article'), cameFrom = 'help';
  reading.append(heading('Help', function () { go(cameFrom); }), articleBody);
  function article(f) {
    cameFrom = view === 'home' ? 'home' : 'help';
    articleBody.textContent = '';
    // Cleaned on the server (App\\Support\\RichText) before it is sent.
    var text = el('div', 'sp-rich'); text.innerHTML = f.html;
    text.querySelectorAll('a').forEach(function (a) { a.target = '_blank'; a.rel = 'noopener'; });
    articleBody.append(el('h3', '', f.title), text, el('p', 'sp-empty', 'Still stuck?'), button('Send us a message', function () { openChat(null); }, 'sp-primary'));
    go('article');
  }

  /* Chat */
  var chat = el('div', 'sp-view'), chatHead = el('header', 'sp-head sp-chathead'), who = el('div', 'sp-who'), whoName = el('h2'), whoSub = el('small');
  var avatar = el('span', 'sp-avatar');
  var names = el('div'); names.append(whoName, whoSub); who.append(avatar, names);
  var menu = el('div', 'sp-menu'); menu.hidden = true;
  var endChat = button('End chat', function () {
    if (endChat.textContent === 'End chat') { endChat.textContent = 'Tap again to end'; return; }
    menu.hidden = true; act({ do: 'close' });
  });
  menu.append(button('Start a new chat', function () { openChat(null); }), endChat);
  var more = iconButton('more', 'Chat options', function () { endChat.textContent = 'End chat'; menu.hidden = !menu.hidden; });
  chatHead.append(iconButton('back', 'Back to messages', function () { go('messages'); }), who, more, iconButton('close', 'Close support', function () { toggle(false); }), menu);

  var scroll = el('div', 'sp-scroll sp-chatscroll'), intro = el('div'), stream = el('div'), extra = el('div');
  scroll.append(intro, stream, extra); scroll.setAttribute('aria-live', 'polite');
  var thread = S.thread(stream, { agent: false, scroller: scroll, answer: function (id, values) {
    return api('/tickets/' + current + '/forms/' + id, { answers: values }).then(function () { refresh(); load(); });
  } });

  var composer = el('form', 'sp-composer'), text = el('textarea'), tools = el('div', 'sp-composertools'), emojis = el('div', 'sp-emojis');
  text.placeholder = 'Message...'; text.rows = 1; text.maxLength = 4000; text.setAttribute('aria-label', 'Message');
  // Kept out of the page, so the dashboard's asset pop-up does not take over this input.
  var file = el('input'); file.type = 'file'; file.accept = 'image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime';
  emojis.hidden = true;
  '😀 😊 😂 😍 🤔 😅 😢 😡 👍 👎 🙏 👏 🎉 🔥 ❤️ ✅ ❌ ⚠️ 💳 📦 🛒 📷 ⏳ 👋'.split(' ').forEach(function (e) {
    emojis.append(button(e, function () { text.setRangeText(e, text.selectionStart, text.selectionEnd, 'end'); emojis.hidden = true; text.focus(); grow(); }));
  });
  var send = iconButton('up', 'Send message', null, 'sp-sendbtn'); send.type = 'submit';
  tools.append(iconButton('clip', 'Add a picture or video', function () { file.click(); }), iconButton('smile', 'Add an emoji', function () { emojis.hidden = !emojis.hidden; }), send);
  composer.append(emojis, text, tools);
  var ended = el('div', 'sp-newbar'); ended.append(button('Start a new chat', function () { openChat(null); }, 'sp-primary'));
  var error = el('div', 'sp-problem sp-chaterror'); error.setAttribute('role', 'alert');
  chat.append(chatHead, scroll, error, composer, ended);

  /* Bottom tabs, connection bar, floating button */
  var nav = el('nav', 'sp-nav'), tabs = {}, navDot;
  [['home', 'Home'], ['messages', 'Messages'], ['help', 'Help']].forEach(function (t) {
    var b = button('', function () { go(t[0]); }); b.append(icon(t[0] === 'messages' ? 'chat' : t[0]), el('span', '', t[1]));
    if (t[0] === 'messages') { navDot = el('i', 'sp-count'); navDot.hidden = true; b.append(navDot); }
    tabs[t[0]] = b; nav.append(b);
  });
  var offline = el('div', 'sp-offline'); offline.hidden = true; offline.setAttribute('role', 'status');
  offline.append(el('span', '', "Can't load new messages"), button('Reconnect', function () { if (expired) location.reload(); else { load(); refresh(); } }));
  var launcher = button('', function () { toggle(!open); }, 'sp-launch'), badge = el('i', 'sp-count'); badge.hidden = true;
  launcher.append(icon('chat'), icon('down'), badge); launcher.setAttribute('aria-label', 'Open support'); launcher.title = 'Support';

  var views = { home: home, messages: messages, help: help, article: reading, chat: chat };
  Object.keys(views).forEach(function (k) { panel.append(views[k]); });
  panel.append(nav, offline); root.append(panel, launcher);

  function toggle(on) {
    open = on; panel.hidden = !on; root.classList.toggle('sp-isopen', on);
    launcher.setAttribute('aria-label', on ? 'Close support' : 'Open support'); launcher.setAttribute('aria-expanded', on);
    if (on) { load(); refresh(); loadHelp(); }
  }
  function go(name) {
    view = name; menu.hidden = true; emojis.hidden = true;
    Object.keys(views).forEach(function (k) { views[k].hidden = k !== name; });
    nav.hidden = name === 'chat' || name === 'article';
    Object.keys(tabs).forEach(function (k) { tabs[k].setAttribute('aria-current', k === name ? 'page' : 'false'); });
  }

  // The greeting at the top of a chat. Topic chips show only before the chat exists.
  function greet(withTopics) {
    intro.textContent = '';
    intro.append(el('p', 'sp-note', 'Ask us anything, or share your feedback.'));
    var item = el('div', 'sp-item'); item.append(el('div', 'sp-bubble', 'Hi! What do you need help with?'), el('small', 'sp-meta', 'Pip'));
    intro.append(item);
    if (!withTopics) return;
    var chips = el('div', 'sp-chips');
    topics.forEach(function (t) {
      chips.append(button(t, function () { if (t === 'Something else') text.focus(); else submit(t, null); }));
    });
    intro.append(chips);
  }

  function header(t) {
    var agent = t && t.agent;
    whoName.textContent = agent || 'Pip';
    whoSub.textContent = !t ? 'The team can also help' : t.status === 'closed' ? 'This chat is closed' : agent ? 'Support team' : 'We will reply here and by email';
    avatar.textContent = (agent || 'P').charAt(0).toUpperCase();
  }

  function openChat(id) {
    current = id; ticket = null; run++; state = ''; thread.clear(); extra.textContent = ''; error.textContent = ''; text.value = ''; file.value = '';
    greet(!id); header(null); composer.hidden = false; ended.hidden = true; more.hidden = !id;
    go('chat'); grow(); refresh();
    if (!id && window.matchMedia('(min-width:481px)').matches) text.focus();
  }

  function load() {
    api('/tickets').then(function (d) {
      online(); tickets = d.tickets; list.textContent = ''; recent.textContent = '';
      tickets.forEach(function (t) { list.append(chatRow(t)); });
      if (!tickets.length) list.append(el('p', 'sp-empty', 'No messages yet. When you write to us, the chat is kept here.'));
      if (tickets.length) { var box = el('div', 'sp-box'); box.append(chatRow(tickets[0])); recent.append(box); }
      var unread = tickets.filter(function (t) { return t.unread; }).length;
      [badge, navDot].forEach(function (n) { n.hidden = !unread; n.textContent = unread; });
    }).catch(lost);
  }
  function chatRow(t) {
    var status = t.status === 'closed' ? 'Closed' : t.agent || 'Waiting for an agent';
    var b = row(t.subject, status + ' · ' + S.when(t.at), function () { openChat(t.id); });
    if (t.unread) b.classList.add('sp-unread');
    return b;
  }

  function lost(e) { expired = e.status === 401 || e.status === 419; offline.hidden = false; }
  function online() { offline.hidden = true; }
  function fail(e) { error.textContent = e.message; }
  function act(data) { api('/tickets/' + current + '/action', data).then(function () { state = ''; refresh(); load(); }).catch(fail); }

  function rating(t) {
    extra.textContent = '';
    if (t.status !== 'closed') return;
    if (t.rating) { extra.append(el('p', 'sp-note', 'You rated this chat ' + t.rating + ' of 5' + (t.comment ? ': ' + t.comment : ''))); return; }
    var box = el('div', 'sp-rate'), stars = el('div', 'sp-stars'), comment = el('textarea'), score = 0;
    comment.placeholder = 'Add a comment (optional)'; comment.maxLength = 500;
    var submit = button('Send rating', function () { act({ do: 'rate', rating: score, comment: comment.value }); }, 'sp-primary'); submit.disabled = true;
    [1, 2, 3, 4, 5].forEach(function (n) {
      var s = button('★', function () { score = n; submit.disabled = false; stars.querySelectorAll('button').forEach(function (x, i) { x.classList.toggle('on', i < n); }); });
      s.setAttribute('aria-label', n + ' of 5'); stars.append(s);
    });
    box.append(el('strong', '', 'How was this chat?'), stars, comment, submit);
    extra.append(box); box.scrollIntoView({ block: 'nearest' });
  }

  function refresh() {
    if (!current || !open || view !== 'chat' || document.hidden) return;
    var mine = run;
    api('/tickets/' + current).then(function (d) {
      if (mine !== run) return;
      online();
      var first = !ticket; ticket = d.ticket;
      thread.show(d.messages);
      if (first) scroll.scrollTop = scroll.scrollHeight;
      var next = [ticket.status, ticket.agent_id, ticket.rating].join();
      if (next === state) return;
      state = next; header(ticket);
      composer.hidden = ticket.status === 'closed'; ended.hidden = !composer.hidden; more.hidden = false; endChat.hidden = composer.hidden;
      rating(ticket);
    }).catch(function (e) { if (mine === run) lost(e); });
  }

  function grow() { text.style.height = 'auto'; if (text.scrollHeight) text.style.height = Math.min(text.scrollHeight, 110) + 'px'; send.disabled = !text.value.trim(); }
  text.oninput = grow;
  text.onkeydown = function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); composer.requestSubmit(); } };
  composer.onsubmit = function (e) { e.preventDefault(); if (text.value.trim()) submit(text.value.trim(), null); };
  file.onchange = function () { if (file.files.length) submit(text.value.trim(), file.files[0]); };

  // Creates the chat on the first message, then sends.
  function submit(words, f) {
    if (sending) return;
    if (f && f.size > 25 * 1048576) { fail(new Error('Files can be up to 25 MB.')); file.value = ''; return; }
    sending = true; send.disabled = true; error.textContent = ''; panel.classList.add('sp-busy');
    var created = !current, mine = run;
    var ready = current ? Promise.resolve(current) : api('/tickets', { body: words }).then(function (d) {
      if (mine === run) { current = d.id; greet(false); more.hidden = false; }
      return d.id;
    });
    ready.then(function (id) {
      if (f) return S.upload(api, id, f, { body: created ? null : words });
      if (!created) return api('/tickets/' + id + '/send', { body: words });
    }).then(function () { if (mine === run && text.value.trim() === words) text.value = ''; refresh(); load(); })
      .catch(fail).then(function () { sending = false; panel.classList.remove('sp-busy'); file.value = ''; grow(); });
  }

  panel.addEventListener('keydown', function (e) { if (e.key === 'Escape') { toggle(false); launcher.focus(); } });
  go('home'); grow();
  var wanted = new URLSearchParams(location.search).get('support');
  if (wanted) { toggle(true); openChat(wanted); }
  load();
  setInterval(function () { if (!document.hidden) { refresh(); load(); } }, 3000);
})();
