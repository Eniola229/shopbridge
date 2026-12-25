<div class="mb-3"><label class="form-label" for="pic">Upload a picture (PNG, JPG or WebP, up to 5 MB)</label><input type="file" class="form-control" id="pic" accept="image/png,image/jpeg,image/webp"><input class="form-control mt-1" id="pic-url" readonly aria-label="Picture link" placeholder="The picture link appears here: copy it where you need it"><div class="form-text" id="pic-state" role="status"></div></div>
<script>
document.getElementById('pic').addEventListener('change', async (e) => {
  const file = e.target.files[0], state = document.getElementById('pic-state');
  if (!file) return;
  const post = async (url, body) => {
    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify(body) });
    const j = await r.json();
    if (!r.ok) throw new Error(j.message);
    return j;
  };
  try {
    state.textContent = 'Uploading';
    const signed = await post(@json(route('admin.content.presign', [], false)), { type: file.type, size: file.size });
    const put = await fetch(signed.url, { method: 'PUT', headers: { 'Content-Type': file.type }, body: file });
    if (!put.ok) throw new Error('R2 refused the file. Check the CORS rule.');
    document.getElementById('pic-url').value = (await post(@json(route('admin.content.complete', [], false)), {})).url;
    state.textContent = 'Uploaded';
  } catch (err) { state.textContent = err.message || 'Upload failed'; }
});
</script>
