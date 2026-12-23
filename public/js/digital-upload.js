/* Send a digital product file to private storage, then reload the list. */
(function () {
  var input = document.getElementById('digital-file');
  if (!input) return;
  input.addEventListener('change', function () {
    var file = input.files[0], status = document.getElementById('file-status');
    if (!file) return;
    status.textContent = 'Uploading ' + file.name + '...';
    input.disabled = true;
    window.sbUpload(file, { presign: input.dataset.presign, complete: input.dataset.complete }, 'file', { name: file.name })
      .then(function () { window.location.reload(); })
      .catch(function (err) { status.textContent = err.message; input.disabled = false; input.value = ''; });
  });
})();
