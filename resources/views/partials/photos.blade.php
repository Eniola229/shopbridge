{{-- Photo picker: uploads straight to R2 and keeps the object keys in images[]. --}}
<div data-photos data-presign="{{ route('app.uploads.presign') }}" data-complete="{{ route('app.uploads.complete') }}" data-purpose="{{ $purpose }}">
  <div class="d-flex flex-wrap gap-2 mb-2" data-list>
    @foreach ($keys as $key)
      <figure class="m-0 text-center"><img src="{{ rtrim((string) config('r2.public_url'), '/') }}/{{ $key }}" alt="" class="rounded-3 border d-block mb-1" style="width:104px;height:104px;object-fit:cover"><input type="hidden" name="images[]" value="{{ $key }}"><button type="button" class="btn btn-sm btn-outline-danger" data-drop>Remove</button></figure>
    @endforeach
  </div>
  <input type="file" class="form-control" accept="image/png,image/jpeg,image/webp" multiple aria-label="Add photos">
  <p class="small text-body-secondary mb-0" role="status" data-note></p>
</div>
@once
@push('scripts')
<script src="{{ asset('js/uploader.js') }}"></script>
<script>
document.querySelectorAll('[data-photos]').forEach(function (box) {
  var list = box.querySelector('[data-list]'), note = box.querySelector('[data-note]'), input = box.querySelector('input[type=file]');
  list.addEventListener('click', function (e) { if (e.target.hasAttribute('data-drop')) e.target.closest('figure').remove(); });
  input.addEventListener('change', function () {
    Array.from(input.files).reduce(function (chain, file) {
      return chain.then(function () {
        if (list.children.length >= 8) { note.textContent = 'Eight photos is the most.'; return; }
        note.textContent = 'Uploading ' + file.name + '...';
        return window.sbUpload(file, box.dataset, box.dataset.purpose).then(function (r) {
          var f = document.createElement('figure'); f.className = 'm-0 text-center';
          var img = document.createElement('img'); img.src = r.url; img.alt = ''; img.className = 'rounded-3 border d-block mb-1'; img.style.cssText = 'width:104px;height:104px;object-fit:cover';
          var hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.name = 'images[]'; hidden.value = r.key;
          var drop = document.createElement('button'); drop.type = 'button'; drop.className = 'btn btn-sm btn-outline-danger'; drop.textContent = 'Remove'; drop.setAttribute('data-drop', '');
          f.append(img, hidden, drop); list.append(f); note.textContent = '';
        });
      });
    }, Promise.resolve()).catch(function (err) { note.textContent = err.message; });
  });
});
</script>
@endpush
@endonce
