(() => {
  const box = document.getElementById('media');
  const msg = document.getElementById('media-msg');
  const say = (t) => { msg.textContent = t; msg.classList.remove('d-none'); };
  const post = async (url, body) => {
    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify(body) });
    const data = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(data.message || 'Upload failed.');
    return data;
  };
  box.addEventListener('change', async (e) => {
    const input = e.target.closest('input[data-slot]');
    const file = input && input.files[0];
    if (!file) return;
    input.disabled = true;
    say('Uploading ' + file.name + '...');
    try {
      const { url } = await post(box.dataset.presign, { slot: input.dataset.slot, type: file.type, size: file.size });
      const put = await fetch(url, { method: 'PUT', headers: { 'Content-Type': file.type }, body: file });
      if (!put.ok) throw new Error('R2 refused the file. Check the bucket CORS rules.');
      await post(box.dataset.complete, {});
      location.reload();
    } catch (err) {
      say(err.message);
      input.disabled = false;
      input.value = '';
    }
  });
})();
