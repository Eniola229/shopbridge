/* Send a picture straight to storage: ask for signed links, upload (in parts when large), then let the server check it. */
window.sbUpload = function (file, urls, purpose, extra) {
  var token = document.querySelector('meta[name=csrf-token]').content;

  function post(url, body) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error(j.message || 'Upload failed.'); return j; }); });
  }

  // One retry, so a short network drop does not lose a large upload.
  function put(url, body, headers, again) {
    return fetch(url, { method: 'PUT', headers: headers, body: body })
      .then(function (r) { if (!r.ok) throw new Error('Storage refused the file.'); })
      .catch(function (err) { if (again) throw err; return put(url, body, headers, true); });
  }

  return post(urls.presign, Object.assign({ type: file.type, size: file.size, name: file.name, purpose: purpose }, extra || {})).then(function (p) {
    var sent;
    if (p.parts) {
      sent = p.parts.reduce(function (chain, url, i) {
        return chain.then(function () { return put(url, file.slice(i * p.part_size, (i + 1) * p.part_size), {}); });
      }, Promise.resolve());
    } else {
      sent = put(p.url, file, { 'Content-Type': file.type });
    }
    return sent.then(function () { return post(urls.complete, { id: p.id }); });
  });
};
