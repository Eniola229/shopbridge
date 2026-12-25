{{-- A starting picture, uploaded or chosen from the library. --}}
<script src="{{ asset('js/uploader.js') }}"></script>
<script>
(function () {
  var input = document.getElementById('pic');
  if (!input) return;
  input.addEventListener('change', function () {
    if (!this.files[0]) return;
    window.sbUpload(this.files[0], { presign: @json(route('app.uploads.presign')), complete: @json(route('app.uploads.complete')) }, 'product').then(function (d) {
      document.getElementById('source').value = d.key;
      var img = document.getElementById('pic-preview'); img.src = d.url; img.hidden = false;
    }).catch(function (e) { alert(e.message); });
  });
})();
</script>
