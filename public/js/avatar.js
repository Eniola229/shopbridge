/* Profile picture. */
(function () {
  var input = document.getElementById('avatar-file');
  if (!input) return;
  input.addEventListener('change', function () {
    var file = input.files[0], status = document.getElementById('avatar-status');
    if (!file) return;
    input.disabled = true;
    status.textContent = 'Uploading...';
    window.sbUpload(file, { presign: input.dataset.presign, complete: input.dataset.complete }, 'avatar')
      .then(function () { window.location.reload(); })
      .catch(function (err) { status.textContent = err.message; input.disabled = false; input.value = ''; });
  });
})();
