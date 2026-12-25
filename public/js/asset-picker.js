/* One pop-up for every upload. It hands the choice back to the page's own file input, so page code stays the same. */
(function () {
  var listUrl = document.currentScript.dataset.url, upload = window.sbUpload, chosen = {};
  if (!upload || !window.HTMLDialogElement) return;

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
    var library = purpose === 'product' || purpose === 'bookable' || purpose === 'chat';
    var dialog = el('dialog', 'card p-3'), tabs = el('div', 'd-flex gap-2 flex-wrap mb-2'), body = el('div'), picked = {}, request = 0;
    dialog.style.cssText = 'width:min(720px,94vw);max-height:85vh;overflow:auto';
    var close = el('button', 'btn btn-sm btn-link ms-auto', 'Close'), use = el('button', 'btn btn-primary mt-2', 'Use selected');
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
      tabs.querySelectorAll('[data-tab]').forEach(function (b) { b.className = 'btn btn-sm ' + (b === button ? 'btn-primary' : 'btn-outline-primary'); });
      body.textContent = ''; picked = {}; request++;
      use.hidden = tab === 'upload';
      if (tab === 'upload') {
        var fresh = el('input', 'form-control'); fresh.type = 'file'; fresh.accept = input.accept; fresh.multiple = input.multiple; fresh.dataset.picker = 'own';
        fresh.onchange = function () { if (fresh.files.length) { give(input, Array.from(fresh.files)); dialog.close(); } };
        body.append(fresh);
        return;
      }
      var search = el('input', 'form-control mb-2'), grid = el('div', 'row g-2'), more = el('button', 'btn btn-sm btn-outline-secondary mt-2', 'Load more'), page = 1, timer;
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
            if (reset && !d.items.length) grid.append(el('p', 'col-12', 'No ' + tab + ' here yet.'));
            d.items.forEach(function (a) {
              var cell = el('div', 'col-4 col-md-3'), pick = el('button', 'btn btn-outline-secondary w-100 p-1');
              if (tab === 'images') { var img = el('img', 'w-100'); img.src = a.url; img.alt = a.name; img.loading = 'lazy'; img.style.cssText = 'height:90px;object-fit:cover'; pick.append(img); }
              pick.append(el('div', 'small text-truncate', a.name));
              pick.onclick = function () {
                if (!input.multiple) { picked = {}; grid.querySelectorAll('button').forEach(function (b) { b.classList.remove('active'); }); }
                if (picked[a.key]) { delete picked[a.key]; pick.classList.remove('active'); } else { picked[a.key] = a; pick.classList.add('active'); }
              };
              cell.append(pick); grid.append(cell);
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
    tabs.append(close);
    dialog.append(tabs, body, use);
    document.body.append(dialog);
    dialog.showModal();
  }

  document.querySelectorAll('input[type=file]').forEach(function (input) {
    // Forms that post a file to the server (CSV import) are not asset uploads.
    if (input.form && input.form.enctype === 'multipart/form-data') return;
    var button = el('button', 'btn btn-outline-primary d-block mb-2', input.multiple ? 'Choose files' : 'Choose file');
    button.onclick = function () { open(input); };
    input.classList.add('d-none');
    input.before(button);
  });
})();
