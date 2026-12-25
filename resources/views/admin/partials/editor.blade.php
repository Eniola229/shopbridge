{{-- Jodit (MIT licence), served from our own server. Turns every textarea[data-rich] into a rich text editor. --}}
@push('scripts')
<link rel="stylesheet" href="{{ asset('vendor/jodit/jodit.min.css') }}?v=4.22.4">
<style>.jodit-wysiwyg img{max-width:100%;height:auto}.jodit-container{color:#0F172A}</style>
<script src="{{ asset('vendor/jodit/jodit.min.js') }}?v=4.22.4"></script>
<script>
(function () {
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const post = async (url, body) => {
    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) });
    const j = await r.json();
    if (!r.ok) throw new Error(j.message);
    return j;
  };
  // Pictures go straight from the browser to R2, then the server checks them.
  const upload = async (file) => {
    const signed = await post(@json(route('admin.content.presign', [], false)), { type: file.type, size: file.size });
    const put = await fetch(signed.url, { method: 'PUT', headers: { 'Content-Type': file.type }, body: file });
    if (!put.ok) throw new Error('R2 refused the file. Check the CORS rule.');
    return (await post(@json(route('admin.content.complete', [], false)), {})).url;
  };
  const picture = {
    name: 'picture', icon: 'image', tooltip: 'Upload a picture (PNG, JPG or WebP, up to 5 MB)',
    exec: (editor) => {
      editor.s.save();
      const input = Object.assign(document.createElement('input'), { type: 'file', accept: 'image/png,image/jpeg,image/webp' });
      input.addEventListener('change', async () => {
        if (!input.files[0]) return;
        try {
          const url = await upload(input.files[0]);
          editor.s.restore();
          const img = editor.createInside.element('img');
          img.src = url; img.alt = input.files[0].name.replace(/\.[^.]+$/, ''); img.style.maxWidth = '100%';
          editor.s.insertNode(img); editor.synchronizeValues();
        } catch (e) { alert(e.message || 'Upload failed'); }
      });
      input.click();
    },
  };
  const button = {
    name: 'cta', text: 'Button', tooltip: 'Add a link styled as a button',
    exec: (editor) => {
      editor.s.save();
      const text = prompt('Button text'); if (!text) return;
      const url = prompt('Link (https://...)'); if (!url || !/^https:\/\//i.test(url)) return alert('The link must start with https://');
      editor.s.restore();
      const a = editor.createInside.element('a');
      a.href = url; a.textContent = text;
      a.setAttribute('style', 'display:inline-block;background-color:#0F172A;color:#ffffff;padding:12px 20px;border-radius:8px;text-decoration:none');
      editor.s.insertNode(a); editor.synchronizeValues();
    },
  };
  document.querySelectorAll('textarea[data-rich]').forEach((area) => {
    const merge = (area.dataset.merge || '').split(',').filter(Boolean).map((tag) => ({ name: tag, text: tag, tooltip: 'Insert ' + tag, exec: (editor) => { editor.s.insertHTML(tag); editor.synchronizeValues(); } }));
    const editor = Jodit.make(area, {
      height: 460, toolbarAdaptive: false, toolbarSticky: false, askBeforePasteHTML: false, askBeforePasteFromWord: false,
      beautifyHTML: false, sourceEditor: 'area', hidePoweredByJodit: true,
      buttons: ['paragraph', 'bold', 'italic', 'underline', 'strikethrough', '|', 'brush', 'fontsize', 'align', '|', 'ul', 'ol', 'indent', 'outdent', '|',
        'link', picture, button, 'table', 'hr', ...merge, '|', 'eraser', 'undo', 'redo', 'preview', 'source', 'fullsize'],
      disablePlugins: ['file', 'video', 'speech-recognize', 'ai-assistant', 'powered-by-jodit'],
    });
    editor.events.on('change', () => document.dispatchEvent(new CustomEvent('rich:change')));
  });
})();
</script>
@endpush
