/* Add or edit a product, one step at a time. */
(function () {
  var form = document.getElementById('wz');
  if (!form) return;
  var steps = [].slice.call(form.querySelectorAll('[data-step]'));
  var dots = [].slice.call(document.querySelectorAll('#wz-progress li'));
  var back = document.getElementById('back'), next = document.getElementById('next'), save = document.getElementById('save');
  var token = document.querySelector('meta[name=csrf-token]').content;
  var current = 0, uploading = 0;

  function field(id) { return document.getElementById(id); }

  // A step can be left only when its own fields are valid.
  function valid(n) {
    var price = field('price'), old = field('compare_at');
    old.setCustomValidity(old.value && price.value && Number(old.value) <= Number(price.value) ? 'The old price must be higher than the selling price.' : '');
    var bad = [].slice.call(steps[n].querySelectorAll('input,select,textarea')).filter(function (el) { return !el.checkValidity(); })[0];
    if (!bad) return true;
    show(n);
    bad.reportValidity();
    return false;
  }

  function show(n) {
    current = n;
    steps.forEach(function (s, i) { s.hidden = i !== n; });
    dots.forEach(function (d, i) { d.className = i < n ? 'done' : (i === n ? 'current' : ''); });
    back.disabled = n === 0;
    next.hidden = n === steps.length - 1;
    save.hidden = !next.hidden;
    if (next.hidden) review();
  }

  function go(n) {
    if (uploading) return;
    for (var i = 0; i < n; i++) { if (!valid(i)) return; }
    show(n);
  }

  function review() {
    var rows = [
      ['Name', field('name').value], ['Category', field('category').value || 'None'], ['SKU', field('sku').value || 'None'],
      ['Photos', form.querySelectorAll('[data-photo]').length], ['Price', field('price').value], ['Old price', field('compare_at').value || 'None'],
      ['Stock', field('stock').value === '' ? 'Not tracked' : field('stock').value], ['Options', form.querySelectorAll('[data-variant]').length]
    ];
    var box = field('review');
    box.textContent = '';
    rows.forEach(function (r) {
      var dt = document.createElement('dt'), dd = document.createElement('dd');
      dt.className = 'col-sm-3'; dd.className = 'col-sm-9'; dt.textContent = r[0]; dd.textContent = r[1];
      box.appendChild(dt); box.appendChild(dd);
    });
  }

  next.addEventListener('click', function () { go(current + 1); });
  back.addEventListener('click', function () { if (!uploading && current > 0) show(current - 1); });
  dots.forEach(function (d, i) { d.querySelector('a').addEventListener('click', function (e) { e.preventDefault(); go(i); }); });
  form.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.tagName === 'INPUT' && current < steps.length - 1) { e.preventDefault(); go(current + 1); }
  });
  form.addEventListener('submit', function (e) {
    for (var i = 0; i < steps.length; i++) { if (!valid(i)) { e.preventDefault(); return; } }
    if (uploading) { e.preventDefault(); return; }
    save.disabled = true;
  });

  var nextVariant = Date.now();
  field('add-variant').addEventListener('click', function () {
    var i = nextVariant++, row = document.createElement('div');
    row.className = 'row g-2 mb-2'; row.setAttribute('data-variant', '');
    row.innerHTML = '<div class="col-md-5"><input class="form-control" name="variants[' + i + '][name]" placeholder="Option name, for example Large / Red" aria-label="Option name" required></div>' +
      '<div class="col-5 col-md-3"><input class="form-control" type="number" step="0.01" min="0" name="variants[' + i + '][price]" placeholder="Price" aria-label="Option price"></div>' +
      '<div class="col-4 col-md-2"><input class="form-control" type="number" min="0" name="variants[' + i + '][stock]" placeholder="Stock" aria-label="Option stock"></div>' +
      '<div class="col-3 col-md-2 d-grid"><button type="button" class="btn btn-outline-danger" data-remove>Remove</button></div>';
    field('variants').appendChild(row);
    row.querySelector('input').focus();
  });
  form.addEventListener('click', function (e) {
    var b = e.target.closest('[data-remove]');
    if (b) b.closest('[data-variant],[data-photo]').remove();
  });

  // Photos: ask for a signed link, send the file to R2, then let the server check it.
  function post(url, body) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error(j.message || 'Upload failed.'); return j; }); });
  }
  function add(key, url) {
    var f = document.createElement('figure'); f.className = 'm-0 text-center'; f.setAttribute('data-photo', '');
    var img = document.createElement('img'); img.src = url; img.alt = ''; img.className = 'rounded-3 border d-block mb-1'; img.style.cssText = 'width:104px;height:104px;object-fit:cover';
    var input = document.createElement('input'); input.type = 'hidden'; input.name = 'images[]'; input.value = key;
    var btn = document.createElement('button'); btn.type = 'button'; btn.className = 'btn btn-sm btn-outline-danger'; btn.setAttribute('data-remove', ''); btn.textContent = 'Remove';
    f.appendChild(img); f.appendChild(input); f.appendChild(btn); field('photos').appendChild(f);
  }
  field('files').addEventListener('change', function () {
    var status = field('upload-status'), room = 8 - form.querySelectorAll('[data-photo]').length;
    var list = [].slice.call(this.files, 0, Math.max(0, room));
    this.value = '';
    list.forEach(function (file) {
      uploading++; next.disabled = true; status.textContent = 'Uploading...';
      var id;
      post(form.dataset.presign, { type: file.type, size: file.size })
        .then(function (p) { id = p.id; return fetch(p.url, { method: 'PUT', headers: { 'Content-Type': file.type }, body: file }); })
        .then(function (r) { if (!r.ok) throw new Error('Storage refused the file.'); return post(form.dataset.complete, { id: id }); })
        .then(function (done) { add(done.key, done.url); status.textContent = 'Uploaded.'; })
        .catch(function (err) { status.textContent = file.name + ': ' + err.message; })
        .then(function () { uploading--; if (!uploading) next.disabled = false; });
    });
  });

  show(0);
})();
