<?php
/**
 * In-page Job Seeker register modal.
 * Open with: data-open-worker-register, href ending /worker-register,
 * or window.HomeHelpWorkerRegister.open()
 */
if (!defined('BASE_URL')) {
    return;
}
if (!empty($GLOBALS['__hh_worker_register_modal_included'])) {
    return;
}
$GLOBALS['__hh_worker_register_modal_included'] = true;

$hh_wr_csrf   = function_exists('generateCSRFToken') ? generateCSRFToken() : '';
$hh_wr_api    = rtrim(BASE_URL, '/') . '/worker-register-api';
$hh_wr_login  = rtrim(BASE_URL, '/') . '/worker-login';
$hh_wr_terms  = rtrim(BASE_URL, '/') . '/terms';
$hh_wr_privacy= rtrim(BASE_URL, '/') . '/privacy';
$hh_wr_google = rtrim(BASE_URL, '/') . '/google-login?role=provider';
$hh_wr_service = (isset($_GET['service']) && ctype_digit((string)$_GET['service'])) ? (int)$_GET['service'] : 0;
?>
<?php include __DIR__ . '/hh-modal-assets.php'; ?>
<div class="hh-wr-root" id="hhWorkerRegModal" hidden>
  <button type="button" class="hh-wr-backdrop" data-hh-wr-close aria-label="Close"></button>
  <div class="hh-wr-dialog" role="dialog" aria-modal="true" aria-labelledby="hhWrTitle" tabindex="-1">
    <h2 id="hhWrTitle" class="hh-modal-sr-only">Create account</h2>
    <button type="button" class="hh-wr-close" data-hh-wr-close aria-label="Close">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
    </button>

    <div class="hh-wr-tabs" role="tablist">
      <a href="<?= htmlspecialchars($hh_wr_login) ?>" data-open-worker-login data-hh-wr-close role="tab" aria-selected="false">Sign in</a>
      <a href="<?= htmlspecialchars(BASE_URL) ?>/worker-register" class="is-on" role="tab" aria-selected="true">Create account</a>
    </div>

    <div class="hh-wr-alert" id="hhWrAlert" role="alert">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg>
      <span id="hhWrAlertText"></span>
    </div>

    <form id="hhWrForm" method="post" action="<?= htmlspecialchars($hh_wr_api) ?>" novalidate>
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($hh_wr_csrf) ?>"/>
      <input type="hidden" name="service" id="hhWrService" value="<?= (int)$hh_wr_service ?>"/>
      <div class="hh-wr-field">
        <label for="hhWrName">Full name</label>
        <input type="text" id="hhWrName" name="name" placeholder="Jean Claude Habimana" autocomplete="name" required/>
      </div>
      <div class="hh-wr-field">
        <label for="hhWrEmail">Email</label>
        <input type="email" id="hhWrEmail" name="email" placeholder="you@example.com" autocomplete="email" required/>
      </div>
      <div class="hh-wr-field">
        <label for="hhWrPhone">WhatsApp number</label>
        <input type="tel" id="hhWrPhone" name="phone" placeholder="+250 7XX XXX XXX" autocomplete="tel" required/>
      </div>
      <div class="hh-wr-row">
        <div class="hh-wr-field">
          <label for="hhWrPass">Password</label>
          <div class="wrap">
            <input type="password" id="hhWrPass" name="password" placeholder="Min. 8 characters" autocomplete="new-password" required minlength="8" style="padding-right:40px"/>
            <button type="button" class="hh-wr-eye" data-hh-wr-eye="hhWrPass" aria-label="Show password">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
        <div class="hh-wr-field">
          <label for="hhWrPass2">Confirm</label>
          <div class="wrap">
            <input type="password" id="hhWrPass2" name="confirm_password" placeholder="Repeat password" autocomplete="new-password" required minlength="8" style="padding-right:40px"/>
            <button type="button" class="hh-wr-eye" data-hh-wr-eye="hhWrPass2" aria-label="Show password">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
      </div>
      <label class="hh-wr-terms">
        <input type="checkbox" name="terms" value="1" id="hhWrTerms" required/>
        <span>I agree to the <a href="<?= htmlspecialchars($hh_wr_terms) ?>" target="_blank" rel="noopener">Terms</a> and <a href="<?= htmlspecialchars($hh_wr_privacy) ?>" target="_blank" rel="noopener">Privacy Policy</a></span>
      </label>
      <button type="submit" class="hh-wr-submit" id="hhWrSubmit">
        <span>Create account</span>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
      </button>
    </form>

    <div class="hh-wr-div">or</div>
    <a class="hh-wr-google" href="<?= htmlspecialchars($hh_wr_google) ?>">
      <svg viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
        <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
        <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
        <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l3.66-2.84z" fill="#FBBC05"/>
        <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
      </svg>
      Continue with Google
    </a>
  </div>
</div>

<script>
(function(){
  if (window.HomeHelpWorkerRegister) return;
  var root = document.getElementById('hhWorkerRegModal');
  if (!root) return;
  var form = document.getElementById('hhWrForm');
  var alertBox = document.getElementById('hhWrAlert');
  var alertText = document.getElementById('hhWrAlertText');
  var submitBtn = document.getElementById('hhWrSubmit');
  var serviceInput = document.getElementById('hhWrService');
  var api = <?= json_encode($hh_wr_api) ?>;
  var lastFocus = null;

  function showError(msg){
    alertText.textContent = msg || 'Something went wrong.';
    alertBox.classList.add('is-on');
  }
  function clearError(){
    alertBox.classList.remove('is-on');
    alertText.textContent = '';
    form.querySelectorAll('input.is-bad').forEach(function(el){ el.classList.remove('is-bad'); });
  }
  function open(opts){
    opts = opts || {};
    if (window.HomeHelpWorkerLogin) HomeHelpWorkerLogin.close();
    if (window.HomeHelpLogin) HomeHelpLogin.close();
    if (window.HomeHelpRegister) HomeHelpRegister.close();
    if (window.HomeHelpBook) HomeHelpBook.close();
    if (window.HomeHelpAdminLogin) HomeHelpAdminLogin.close();
    if (window.HomeHelpStaffLogin) HomeHelpStaffLogin.close();
    if (opts.service && serviceInput) serviceInput.value = String(opts.service);
    lastFocus = document.activeElement;
    root.hidden = false;
    document.body.style.overflow = 'hidden';
    clearError();
    var first = document.getElementById('hhWrName');
    if (first) setTimeout(function(){ first.focus(); }, 40);
  }
  function close(){
    root.hidden = true;
    document.body.style.overflow = '';
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  window.HomeHelpWorkerRegister = { open: open, close: close };

  root.querySelectorAll('[data-hh-wr-close]').forEach(function(el){
    el.addEventListener('click', close);
  });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && !root.hidden) close();
  });

  root.querySelectorAll('[data-hh-wr-eye]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var id = btn.getAttribute('data-hh-wr-eye');
      var input = document.getElementById(id);
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  });

  document.addEventListener('click', function(e){
    var a = e.target.closest('a[data-open-worker-register], a[href*="worker-register"]');
    if (!a) return;
    var href = a.getAttribute('href') || '';
    var path = href.split('?')[0].split('#')[0];
    if (!a.hasAttribute('data-open-worker-register') && !/\/worker-register\/?$/.test(path)) return;
    e.preventDefault();
    var service = 0;
    try {
      var q = href.indexOf('?') >= 0 ? new URLSearchParams(href.split('?')[1] || '') : null;
      if (q && q.get('service')) service = parseInt(q.get('service'), 10) || 0;
    } catch (err) {}
    open({ service: service });
    var mob = document.getElementById('mobileMenu');
    var ham = document.getElementById('hamburger');
    if (mob) mob.classList.remove('open');
    if (ham) ham.classList.remove('open');
  });

  try {
    var q = new URLSearchParams(window.location.search);
    var path = window.location.pathname || '';
    var svc = parseInt(q.get('service') || '0', 10) || 0;
    if (q.get('worker-register') === '1' || window.location.hash === '#worker-register' || /\/worker-register\/?$/.test(path)) {
      open({ service: svc });
    }
  } catch (err) {}

  form.addEventListener('submit', function(e){
    e.preventDefault();
    clearError();
    var name = document.getElementById('hhWrName');
    var email = document.getElementById('hhWrEmail');
    var phone = document.getElementById('hhWrPhone');
    var pass = document.getElementById('hhWrPass');
    var pass2 = document.getElementById('hhWrPass2');
    var terms = document.getElementById('hhWrTerms');
    var bad = false;
    [name, email, phone, pass, pass2].forEach(function(el){
      if (!el.value.trim()) { el.classList.add('is-bad'); bad = true; }
    });
    if (email.value && !/\S+@\S+\.\S+/.test(email.value)) { email.classList.add('is-bad'); bad = true; }
    if (pass.value && pass.value.length < 8) { pass.classList.add('is-bad'); bad = true; }
    if (pass.value !== pass2.value) { pass2.classList.add('is-bad'); bad = true; }
    if (!terms.checked) { bad = true; showError('Please accept the Terms of Service.'); return; }
    if (bad) { showError('Please check the highlighted fields.'); return; }

    var fd = new FormData(form);
    submitBtn.disabled = true;
    submitBtn.querySelector('span').textContent = 'Creating…';

    fetch(api, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function(r){ return r.json().then(function(j){ return { j: j }; }); })
      .then(function(res){
        if (res.j && res.j.ok) {
          window.location.href = res.j.redirect || '/apply';
          return;
        }
        showError((res.j && res.j.error) || 'Could not create account.');
        submitBtn.disabled = false;
        submitBtn.querySelector('span').textContent = 'Create account';
      })
      .catch(function(){
        showError('Network error. Please try again.');
        submitBtn.disabled = false;
        submitBtn.querySelector('span').textContent = 'Create account';
      });
  });
})();
</script>
