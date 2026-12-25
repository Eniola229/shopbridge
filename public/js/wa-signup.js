/* WhatsApp Embedded Signup: Meta's pop-up returns a short-lived code and the account IDs; the server does the rest. */
(function () {
  var box = document.getElementById('wa-signup');
  if (!box) return;
  var button = document.getElementById('wa-start'), error = document.getElementById('wa-error'), form = document.getElementById('wa-form');
  var ids = null, code = null;

  function send() {
    if (!ids || !code) return;
    form.code.value = code;
    form.waba_id.value = ids.waba_id;
    form.phone_number_id.value = ids.phone_number_id;
    form.pin.value = document.getElementById('wa-pin').value;
    form.submit();
  }

  window.addEventListener('message', function (event) {
    var host;
    try { host = new URL(event.origin).hostname; } catch (e) { return; }
    if (host !== 'facebook.com' && !host.endsWith('.facebook.com')) return;
    var data;
    try { data = JSON.parse(event.data); } catch (e) { return; }
    if (data.type !== 'WA_EMBEDDED_SIGNUP') return;
    if (data.data && data.data.phone_number_id && data.data.waba_id) { ids = data.data; send(); }
    else if (data.event === 'CANCEL') error.textContent = 'Signup was cancelled.';
  });

  window.fbAsyncInit = function () {
    FB.init({ appId: box.dataset.app, autoLogAppEvents: true, xfbml: false, version: box.dataset.version });
    button.disabled = false;
  };

  button.addEventListener('click', function () {
    error.textContent = '';
    if (!/^\d{6}$/.test(document.getElementById('wa-pin').value)) { error.textContent = 'Enter a 6-digit PIN first.'; return; }
    FB.login(function (response) {
      if (response.authResponse && response.authResponse.code) { code = response.authResponse.code; send(); }
      else error.textContent = 'Facebook did not complete the sign-in.';
    }, { config_id: box.dataset.config, response_type: 'code', override_default_response_type: true, extras: { setup: {} } });
  });

  var sdk = document.createElement('script');
  sdk.src = 'https://connect.facebook.net/en_US/sdk.js';
  sdk.async = true;
  sdk.onerror = function () { error.textContent = 'Facebook could not be loaded. Use the form below.'; };
  document.body.appendChild(sdk);
})();
