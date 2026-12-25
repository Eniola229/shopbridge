<div class="st-head">
  <a class="st-btn" href="{{ route('app.dashboard') }}" aria-label="Back to dashboard"><x-icon name="arrow-left" /></a>
  <strong>AI Studio</strong><span class="st-gap"></span>
  <button type="button" class="st-btn" id="st-random" title="Surprise me" aria-label="Pick at random"><x-icon name="sparkle-random" /></button>
  <button type="reset" class="st-btn" title="Start again" aria-label="Start again"><x-icon name="rotate-ccw" /></button>
</div>
<nav class="st-tabs">
  <a href="{{ route('app.studio.index') }}" @if ($tab === 'pictures') aria-current="page" @endif>Pictures</a>
  <a href="{{ route('app.videos.index') }}" @if ($tab === 'videos') aria-current="page" @endif>Videos</a>
</nav>
