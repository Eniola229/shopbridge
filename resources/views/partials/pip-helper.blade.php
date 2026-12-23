{{-- Pip, the friendly helper on the public site. Only links to existing pages. --}}
<div class="pz-pip" data-pz-pip>
  <div class="pz-pip-panel" id="pip-panel" role="dialog" aria-label="Pip the helper" hidden>
    <h2>Hi, I am Pip!</h2>
    <p>What would you like to do?</p>
    <a class="main" href="{{ route('register') }}"><x-icon name="rocket" /> Create my account</a>
    <a href="{{ route('features') }}"><x-icon name="layers" /> What can it do?</a>
    <a href="{{ route('pricing') }}"><x-icon name="tag" /> How much does it cost?</a>
    <a href="{{ route('help') }}"><x-icon name="circle-help" /> I have a question</a>
    <a href="{{ route('contact') }}"><x-icon name="mail" /> Talk to a person</a>
  </div>
  <div class="pz-pip-tip" hidden>Need help? Tap me!<button type="button" aria-label="Close">&times;</button></div>
  <button type="button" class="pz-pip-btn" aria-label="Open the helper" aria-expanded="false" aria-controls="pip-panel"><x-mascot :size="76" /></button>
</div>
