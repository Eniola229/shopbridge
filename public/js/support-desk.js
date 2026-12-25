/* Admin chat page: live messages, replies, files and chat forms. Status and transfer are normal page forms. */
(function () {
  var desk = document.getElementById('sp-desk');
  if (!desk || !window.SupportChat) return;
  var S = window.SupportChat, el = S.el, button = S.button, id = desk.dataset.ticket;
  var api = S.client(desk.dataset.base.replace(/\/$/, ''));
  var $ = function (x) { return document.getElementById('sp-' + x); };
  var box = $('thread'), form = $('reply'), text = $('text'), internal = $('internal'), send = $('send'), error = $('error'), builder = $('builder');
  var thread = S.thread(box, { agent: true }), state = null, sending = false;
  var file = el('input'); file.type = 'file'; file.accept = 'image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime';

  // A half-written reply survives the page reload after Update, Transfer or Join.
  var draft = 'sp-draft-' + id;
  try { text.value = sessionStorage.getItem(draft) || ''; } catch (e) {}
  function keep() { try { sessionStorage.setItem(draft, text.value); } catch (e) {} }
  text.addEventListener('input', keep);

  function fail(e) { error.textContent = e.message; }

  // Redraw the side cards when the status, agent or rating changes.
  function side() {
    fetch(location.href, { headers: { Accept: 'text/html' } }).then(function (r) { if (!r.ok || r.redirected) throw 0; return r.text(); }).then(function (html) {
      var next = new DOMParser().parseFromString(html, 'text/html').getElementById('sp-side');
      if (next) $('side').innerHTML = next.innerHTML;
    }).catch(function () {});
  }

  function refresh() {
    if (document.hidden) return; // only a visible tab counts as having seen the chat
    api('/tickets/' + id).then(function (d) {
      $('offline').hidden = true;
      var first = state === null, t = d.ticket, next = [t.status, t.agent_id, t.rating].join();
      thread.show(d.messages);
      if (first) box.scrollTop = box.scrollHeight;
      if (!first && next !== state) side();
      state = next;
      form.hidden = t.status === 'closed'; $('closed').hidden = !form.hidden;
      if (form.hidden) builder.hidden = true;
    }).catch(function () { $('offline').hidden = false; });
  }

  form.onsubmit = function (e) {
    e.preventDefault();
    var words = text.value.trim(), f = file.files[0];
    if (sending || (!words && !f)) return;
    sending = send.disabled = true; error.textContent = '';
    var extra = { body: words || null, internal: internal.checked };
    (f ? S.upload(api, id, f, extra) : api('/tickets/' + id + '/send', extra))
      .then(function () { text.value = ''; keep(); internal.checked = false; refresh(); setTimeout(function () { box.scrollTop = box.scrollHeight; }, 500); })
      .catch(fail).then(function () { sending = send.disabled = false; file.value = ''; });
  };
  text.onkeydown = function (e) { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) form.requestSubmit(); };
  $('attach').onclick = function () { file.click(); };
  file.onchange = function () { if (file.files.length) form.requestSubmit(); }; // choosing a file sends it

  // Name a form, add fields, send it to the user.
  $('ask').onclick = function () {
    builder.textContent = ''; builder.hidden = false;
    var title = el('input', 'form-control mb-2'), rows = el('div');
    title.placeholder = 'Form name, for example Refund request'; title.maxLength = 120; title.setAttribute('aria-label', 'Form name');
    function add() {
      if (rows.children.length >= 15) return;
      var line = el('div', 'row g-2 mb-2 align-items-center');
      var label = el('input', 'form-control'), type = el('select', 'form-select'), need = el('input', 'form-check-input me-1'), wrap = el('label', 'form-check-label', 'Required');
      label.placeholder = 'Field name'; label.maxLength = 120; label.setAttribute('aria-label', 'Field name'); type.setAttribute('aria-label', 'Field type');
      [['text', 'Short answer'], ['textarea', 'Long answer'], ['number', 'Number'], ['date', 'Date'], ['yesno', 'Yes or no']].forEach(function (o) { type.append(new Option(o[1], o[0])); });
      need.type = 'checkbox'; need.checked = true; wrap.prepend(need);
      [['col-md-5', label], ['col-md-3', type], ['col-6 col-md-2', wrap], ['col-6 col-md-2 text-end', button('Remove', function () { line.remove(); }, 'btn btn-sm btn-outline-danger')]].forEach(function (c) {
        var col = el('div', c[0]); col.append(c[1]); line.append(col);
      });
      line.read = function () { return { label: label.value.trim(), type: type.value, required: need.checked }; };
      rows.append(line);
    }
    var go = button('Send form', function () {
      var fields = [].map.call(rows.children, function (r) { return r.read(); });
      if (!title.value.trim() || !fields.length || fields.some(function (f) { return !f.label; })) { fail(new Error('Give the form a name, and name every field.')); return; }
      go.disabled = true; error.textContent = '';
      api('/tickets/' + id + '/send', { form: { title: title.value.trim(), fields: fields } })
        .then(function () { builder.hidden = true; refresh(); })
        .catch(function (e) { go.disabled = false; fail(e); });
    }, 'btn btn-primary');
    var actions = el('div', 'd-flex flex-wrap gap-2');
    actions.append(go, button('Add field', add, 'btn btn-outline-secondary'), button('Cancel', function () { builder.hidden = true; }, 'btn btn-outline-secondary'));
    builder.append(title, rows, actions);
    add(); title.focus();
  };

  $('retry').onclick = function () { location.reload(); };
  refresh();
  setInterval(function () { if (!document.hidden) refresh(); }, 3000);
})();
