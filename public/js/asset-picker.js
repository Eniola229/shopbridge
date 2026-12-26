/* One pop-up for every upload. It hands the choice back to the page's own file input, so page code stays the same. */
(function () {
  var listUrl = document.currentScript.dataset.url, upload = window.sbUpload, chosen = {}, labels = {};
  if (!upload || !window.HTMLDialogElement) return;

  var css = document.createElement('link');
  css.rel = 'stylesheet';
  css.href = document.currentScript.src.replace(/js\/asset-picker\.js.*$/, 'css/asset-picker.css?v=3');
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

  // Does the file fit the page input's "accept" list? Dropped files skip the browser's own filter.
  function fits(file, accept) {
    var rules = (accept || '').toLowerCase().split(',').map(function (r) { return r.trim(); }).filter(Boolean);
    var name = file.name.toLowerCase(), type = file.type.toLowerCase();
    return !rules.length || rules.some(function (r) {
      if (r.charAt(0) === '.') return name.slice(-r.length) === r;
      if (r.slice(-2) === '/*') return type.indexOf(r.slice(0, -1)) === 0;
      return type === r;
    });
  }

  function open(input) {
    var purpose = input.dataset.library || (input.closest('[data-purpose]') || input).dataset.purpose || ({ files: 'product', logo: 'product' })[input.id];
    var library = purpose === 'product' || purpose === 'bookable' || purpose === 'chat';
    var dialog = el('dialog', 'ap'), head = el('div', 'ap-head'), tabs = el('div', 'ap-tabs'), body = el('div', 'ap-body'), foot = el('div', 'ap-foot'), picked = {}, request = 0, current = '', buttons = {};
    var close = el('button', '', 'Close'), use = el('button', 'ap-primary', 'Use selected');
    head.append(el('h2', '', input.multiple ? 'Choose files' : 'Choose a file'), close);
    foot.append(use);
    close.onclick = function () { dialog.close(); };
    dialog.onclose = function () { dialog.remove(); };
    use.onclick = function () {
      var files = Object.values(picked).map(function (a, i) {
        var name = 'asset-' + Date.now() + '-' + i;
        chosen[name] = { key: a.key, url: a.url };
        labels[name] = a.name;
        return new File(['-'], name, { type: a.mime });
      });
      if (files.length) { give(input, files); dialog.close(); }
    };

    function take(list) {
      var all = Array.from(list), good = all.filter(function (f) { return fits(f, input.accept); });
      if (!good.length) {
        var note = body.querySelector('.ap-note');
        if (note) note.textContent = 'That type of file cannot be used here.';
        return;
      }
      give(input, input.multiple ? good : good.slice(0, 1));
      dialog.close();
    }

    function dropZone() {
      var zone = el('div', 'ap-drop'), fresh = el('input'), browse = el('button', 'ap-primary', 'Browse your device'), note = el('p', 'ap-note');
      var types = (input.accept || '').split(',').map(function (t) { return t.trim().split('/').pop().replace(/^\./, '').toUpperCase(); }).filter(function (t) { return t && t !== '*'; });
      zone.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m0 0-5 5m5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg>';
      zone.append(el('strong', '', input.multiple ? 'Drag and drop your files here' : 'Drag and drop your file here'), el('span', '', 'or'), browse);
      if (types.length) zone.append(el('small', '', types.filter(function (t, i) { return types.indexOf(t) === i; }).join(', ')));
      fresh.type = 'file'; fresh.accept = input.accept; fresh.multiple = input.multiple; fresh.hidden = true;
      fresh.onchange = function () { if (fresh.files.length) take(fresh.files); };
      fresh.onclick = function (e) { e.stopPropagation(); };
      zone.onclick = function () { fresh.click(); };
      note.setAttribute('role', 'alert');
      body.append(zone, fresh, note);
    }

    function show(tab) {
      current = tab;
      Object.keys(buttons).forEach(function (k) { buttons[k].setAttribute('aria-pressed', k === tab); });
      body.textContent = ''; picked = {}; request++;
      foot.hidden = tab === 'upload'; use.disabled = true;
      if (tab === 'upload') { dropZone(); return; }
      var search = el('input', 'ap-search'), grid = el('div', 'ap-grid'), more = el('button', 'ap-more', 'Load more'), page = 1, timer;
      search.placeholder = 'Search by name'; search.setAttribute('aria-label', 'Search'); more.hidden = true;
      body.append(search, grid, more);
      function load(reset) {
        var mine = ++request;
        page = reset ? 1 : page + 1;
        fetch(listUrl + '?' + new URLSearchParams({ tab: tab, purpose: purpose, q: search.value, page: page }), { headers: { Accept: 'application/json' } })
          .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
          .then(function (d) {
            if (mine !== request) return;
            if (reset) { grid.textContent = ''; picked = {}; use.disabled = true; }
            more.hidden = !d.more;
            if (reset && !d.items.length) grid.append(el('p', 'ap-empty', 'No ' + tab + ' here yet. Use Upload new to add one.'));
            d.items.forEach(function (a) {
              var pick = el('button', 'ap-item');
              if (tab === 'images') { var img = el('img'); img.src = a.url; img.alt = ''; img.loading = 'lazy'; pick.append(img); }
              pick.append(el('span', '', a.name));
              pick.onclick = function () {
                if (!input.multiple) { picked = {}; grid.querySelectorAll('.ap-item').forEach(function (b) { b.classList.remove('active'); }); }
                if (picked[a.key]) { delete picked[a.key]; pick.classList.remove('active'); } else { picked[a.key] = a; pick.classList.add('active'); }
                use.disabled = !Object.keys(picked).length;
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

    // Dropping anywhere on the pop-up works, whichever tab is open.
    ['dragenter', 'dragover'].forEach(function (type) {
      dialog.addEventListener(type, function (e) {
        if (!Array.from(e.dataTransfer.types).includes('Files')) return;
        e.preventDefault();
        if (current !== 'upload') show('upload');
        dialog.classList.add('over');
      });
    });
    dialog.addEventListener('dragleave', function (e) { if (!dialog.contains(e.relatedTarget)) dialog.classList.remove('over'); });
    dialog.addEventListener('drop', function (e) {
      e.preventDefault();
      dialog.classList.remove('over');
      if (e.dataTransfer.files.length) take(e.dataTransfer.files);
    });

    var list = library ? [['images', 'Images'], ['videos', 'Videos'], ['files', 'Files'], ['upload', 'Upload new']] : [['upload', 'Upload new']];
    list.forEach(function (t) {
      var b = el('button', '', t[1]); b.onclick = function () { show(t[0]); }; buttons[t[0]] = b; tabs.append(b);
    });
    tabs.hidden = list.length === 1;
    dialog.append(head, tabs, body, foot);
    document.body.append(dialog);
    dialog.showModal();
    show(list[0][0]);
  }

  document.querySelectorAll('input[type=file]').forEach(function (input) {
    // Forms that post a file to the server (CSV import) are not asset uploads.
    if (input.form && input.form.enctype === 'multipart/form-data') return;
    // A paperclip-style label already is the button: just open the pop-up from it.
    var icon = input.closest('label.st-btn');
    if (icon) {
      icon.addEventListener('click', function (e) { if (e.target !== input) { e.preventDefault(); open(input); } });
      return;
    }
    var field = el('div', 'ap-field'), button = el('button', 'ap-open', input.multiple ? 'Choose files' : 'Choose file'), names = el('span', 'ap-picked');
    button.onclick = function () { open(input); };
    input.addEventListener('change', function () {
      names.textContent = Array.from(input.files || []).map(function (f) { return labels[f.name] || f.name; }).join(', ');
    });
    field.append(button, names);
    input.style.display = 'none';
    input.classList.add('d-none');
    input.before(field);
  });
})();
