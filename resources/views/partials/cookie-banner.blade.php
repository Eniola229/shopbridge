@if (\App\Support\Consent::read() === null)
<div class="pz-cookie" id="cookie-banner" role="dialog" aria-live="polite" aria-label="Cookie choices">
  <p>We use necessary cookies to run the site. With your OK we also use analytics and advertising cookies. <a href="{{ route('legal', 'cookie-policy') }}">Cookie Policy</a></p>
  <div class="pz-cookie-actions">
    <button type="button" class="pz-btn pz-btn-primary" data-consent="all">Accept all</button>
    <button type="button" class="pz-btn pz-btn-ghost" data-consent="none">Reject non-essential</button>
  </div>
</div>
@endif
