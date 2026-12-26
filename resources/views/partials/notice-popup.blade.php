@php
    // The newest pop-up this person has not closed. Not shown to an admin who is viewing as them.
    $popup = auth('web')->check() && ! session('impersonator')
        ? \Illuminate\Support\Facades\DB::table('app_notifications as n')
            ->leftJoin('notification_broadcasts as b', 'b.id', '=', 'n.broadcast_id')
            ->where('n.user_id', auth('web')->id())->where('n.popup', true)->whereNull('n.popup_seen_at')
            ->where('n.created_at', '>=', now()->subDays(30))
            ->orderByDesc('n.created_at')->orderByDesc('n.id')
            ->first(['n.id', 'n.title', 'n.body', 'n.url', 'b.media_key', 'b.media_type', 'b.button_label'])
        : null;
    $media = $popup && $popup->media_key ? rtrim((string) config('r2.public_url'), '/').'/'.$popup->media_key : null;
@endphp
@if ($popup)
<dialog class="pz-popup" id="notice-popup" aria-labelledby="notice-popup-title" data-seen="{{ route('app.notifications.seen', $popup->id, false) }}">
  <button type="button" class="pz-popup-x" data-popup-close aria-label="Close">&times;</button>
  @if ($media)
    <div class="pz-popup-media">
      @if (str_starts_with($popup->media_type, 'video/'))
        <video src="{{ $media }}" autoplay muted loop controls playsinline preload="auto"></video>
      @else
        <img src="{{ $media }}" alt="">
      @endif
    </div>
  @endif
  <div class="pz-popup-body">
    <h2 id="notice-popup-title">{{ $popup->title }}</h2>
    <p>{{ $popup->body }}</p>
    <div class="pz-popup-actions">
      @if ($popup->url)
        <a class="pz-popup-btn" href="{{ route('app.notifications.open', $popup->id, false) }}">{{ $popup->button_label ?: 'Learn more' }}</a>
        <button type="button" class="pz-popup-later" data-popup-close>Not now</button>
      @else
        <button type="button" class="pz-popup-btn" data-popup-close>Got it</button>
      @endif
    </div>
  </div>
</dialog>
<script>
(() => {
  const box = document.getElementById('notice-popup');
  if (!box.showModal) return;
  box.showModal();
  // Browsers only allow a video to start by itself when it is muted.
  const video = box.querySelector('video');
  if (video) { video.muted = true; video.play().catch(() => {}); }
  // Fires for the buttons and for the Escape key.
  box.addEventListener('close', () => {
    box.querySelector('video')?.pause();
    fetch(box.dataset.seen, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } });
  });
  box.querySelectorAll('[data-popup-close]').forEach((b) => b.addEventListener('click', () => box.close()));
})();
</script>
@endif
