@if (auth('web')->check() && ! session('impersonator') && \App\Services\Notify\WebPush::configured())
<div class="pz-push-ask" id="push-ask" hidden role="dialog" aria-modal="true" aria-labelledby="push-ask-title"
     data-key="{{ config('services.vapid.public') }}" data-user="{{ auth('web')->id() }}" data-save="{{ route('app.notifications.push', [], false) }}">
  <div class="pz-push-card">
    <div class="pz-push-ico"><x-icon name="inbox" /></div>
    <h2 id="push-ask-title">Turn on notifications?</h2>
    <p>Get new orders and important updates in this browser, even when this page is closed.</p>
    <p class="small" id="push-ask-state" role="status"></p>
    <div class="d-flex justify-content-center flex-wrap gap-2">
      <button type="button" class="btn btn-outline-secondary" data-push-no>Not now</button>
      <button type="button" class="btn btn-primary" data-push-yes>Turn on</button>
    </div>
  </div>
</div>
<script>
(() => {
  const box = document.getElementById('push-ask');
  if (!('serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window)) return;
  const dismissed = 'sb_push_no_' + box.dataset.user;
  const read = (store, k) => { try { return window[store].getItem(k); } catch (e) { return null; } };
  const write = (store, k) => { try { window[store].setItem(k, '1'); } catch (e) {} };

  const subscribe = async () => {
    await navigator.serviceWorker.register('/sw.js');
    const reg = await navigator.serviceWorker.ready;
    const raw = atob(box.dataset.key.replace(/-/g, '+').replace(/_/g, '/'));
    const key = Uint8Array.from(raw, (c) => c.charCodeAt(0));
    const sub = await reg.pushManager.getSubscription() || await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
    const r = await fetch(box.dataset.save, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ endpoint: sub.endpoint }) });
    if (!r.ok) throw new Error('not saved');
  };

  // Already allowed in this browser: make sure it is saved for whoever is logged in now.
  if (Notification.permission === 'granted') {
    const done = 'sb_push_saved_' + box.dataset.user;
    if (!read('sessionStorage', done)) subscribe().then(() => write('sessionStorage', done)).catch(() => {});
    return;
  }
  if (Notification.permission !== 'default' || read('localStorage', dismissed)) return;

  const close = () => { write('localStorage', dismissed); box.hidden = true; };
  const show = () => { box.hidden = false; box.querySelector('[data-push-yes]').focus(); };
  box.querySelector('[data-push-no]').addEventListener('click', close);
  box.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
  box.querySelector('[data-push-yes]').addEventListener('click', async () => {
    // Browsers only allow the permission question after a click.
    if (await Notification.requestPermission() !== 'granted') return close();
    try { await subscribe(); box.hidden = true; }
    catch (e) { document.getElementById('push-ask-state').textContent = 'Could not turn notifications on. Try again from the Notifications page.'; }
  });

  // Wait if an announcement pop-up is open.
  const notice = document.getElementById('notice-popup');
  notice?.open ? notice.addEventListener('close', show, { once: true }) : show();
})();
</script>
@endif
