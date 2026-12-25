/* One pop-up for every upload. It hands the choice back to the page's own file input, so page code stays the same. */
(function () {
  var listUrl = document.currentScript.dataset.url, upload = window.sbUpload, chosen = {};
  if (!upload || !window.HTMLDialogElement) return;

  // The pop-up brings its own styles, so it looks the same on dashboard pages and on setup.
  var css = document.createElement('link');
  css.rel = 'stylesheet';
  css.href = document.currentScript.src.replace(/js\/asset-picker\.js.*$/, 'css/asset-picker.css');
  document.head.append(css);

  // An existing asset needs no upload: answer with its stored key.
  window.sbUpload = function (file) {
    return chosen[file.name] ? Promise.resolve(chosen[file.name]) : upload.apply(this, arguments);
  };

  function el(tag, cls, text) { var n = document.createElement(tag); n.className = cls || ''; if (text) n.textContent = text; if (tag === 'button') n.type = 'button'; return n; }

  function give(input, files) {
    var dt = new DataTransfer();
    files.forEach(function (f) { dt.items.add(f); });
    input.files = dt.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function open(input) {
    var purpose = input.dataset.library || (input.closest('[data-purpose]') || input).dataset.purpose || ({ files: 'product', logo: 'product' })[input.id];
    var library = purpose === 'product' || purpose === 'bookable';
    var dialog = el('dialog', 'ap'), head = el('div', 'ap-head'), tabs = el('div', 'ap-tabs'), body = el('div', 'ap-body'), foot = el('div', 'ap-foot'), picked = {}, request = 0;
    var close = el('button', 'ap-close', 'Close'), use = el('button', 'ap-btn', 'Use selected');
    var title = el('h2', '', library ? 'Your files' : 'Upload a file');
    title.id = 'ap-title'; dialog.setAttribute('aria-labelledby', title.id);
    head.append(title, close); foot.append(use);
    close.onclick = function () { dialog.close(); };
    dialog.onclose = function () { dialog.remove(); };
    use.onclick = function () {
      var files = Object.values(picked).map(function (a, i) {
        var name = 'asset-' + Date.now() + '-' + i;
        chosen[name] = { key: a.key, url: a.url };
        return new File(['-'], name, { type: a.mime });
      });
      if (files.length) { give(input, files); dialog.close(); }
    };

    function show(tab, button) {
      tabs.querySelectorAll('[data-tab]').forEach(function (b) { b.setAttribute('aria-pressed', b === button); });
      body.textContent = ''; picked = {}; request++;
      foot.hidden = tab === 'upload';
      if (tab === 'upload') {
        var drop = el('label', 'ap-drop'), fresh = el('input', 'ap-hidden');
        fresh.type = 'file'; fresh.accept = input.accept; fresh.multiple = input.multiple;
        var send = function (list) {
          var files = Array.from(list);
          if (files.length) { give(input, input.multiple ? files : [files[0]]); dialog.close(); }
        };
        fresh.onchange = function () { send(fresh.files); };
        drop.ondragover = function (e) { e.preventDefault(); drop.classList.add('over'); };
        drop.ondragleave = function () { drop.classList.remove('over'); };
        drop.ondrop = function (e) { e.preventDefault(); send(e.dataTransfer.files); };
        drop.append(el('strong', '', input.multiple ? 'Drop your files here' : 'Drop your file here'), el('span', 'ap-btn', 'Browse your device'), fresh);
        body.append(drop);
        return;
      }
      var search = el('input', 'ap-search'), grid = el('div', 'ap-grid'), more = el('button', 'ap-more', 'Load more'), page = 1, timer;
      search.placeholder = 'Search by name'; search.setAttribute('aria-label', 'Search');
      body.append(search, grid, more);
      function load(reset) {
        var mine = ++request;
        page = reset ? 1 : page + 1;
        fetch(listUrl + '?' + new URLSearchParams({ tab: tab, purpose: purpose, q: search.value, page: page }), { headers: { Accept: 'application/json' } })
          .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
          .then(function (d) {
            if (mine !== request) return;
            if (reset) { grid.textContent = ''; picked = {}; }
            more.hidden = !d.more;
            if (reset && !d.items.length) grid.append(el('p', 'ap-empty', 'No ' + tab + ' here yet.'));
            d.items.forEach(function (a) {
              var pick = el('button', 'ap-item');
              if (tab === 'images') { var img = el('img'); img.src = a.url; img.alt = a.name; img.loading = 'lazy'; pick.append(img); }
              pick.append(el('span', '', a.name));
              pick.onclick = function () {
                if (!input.multiple) { picked = {}; grid.querySelectorAll('button').forEach(function (b) { b.classList.remove('active'); }); }
                if (picked[a.key]) { delete picked[a.key]; pick.classList.remove('active'); } else { picked[a.key] = a; pick.classList.add('active'); }
              };
              grid.append(pick);
            });
          })
          .catch(function () { if (mine === request) grid.textContent = 'Your files could not be loaded.'; });
      }
      search.oninput = function () { clearTimeout(timer); timer = setTimeout(function () { load(true); }, 300); };
      more.onclick = function () { load(false); };
      load(true);
    }

    (library ? [['images', 'Images'], ['videos', 'Videos'], ['files', 'Files'], ['upload', 'Upload new']] : [['upload', 'Upload new']]).forEach(function (t, i) {
      var b = el('button', '', t[1]); b.dataset.tab = t[0]; b.onclick = function () { show(t[0], b); }; tabs.append(b);
      if (!i) setTimeout(function () { show(t[0], b); });
    });
    dialog.append(head, tabs, body, foot);
    document.body.append(dialog);
    dialog.showModal();
  }

  document.querySelectorAll('input[type=file]').forEach(function (input) {
    // Forms that post a file to the server (CSV import) are not asset uploads.
    if (input.form && input.form.enctype === 'multipart/form-data') return;
    var button = el('button', 'ap-open', input.multiple ? 'Choose files' : 'Choose file');
    button.onclick = function () { open(input); };
    input.classList.add('d-none');
    input.before(button);
  });
})();
