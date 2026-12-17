<?php
/**
 * In-page hiring (client) register modal.
 * Open with: <a href="/register" data-open-register>…</a>
 * Or: window.HomeHelpRegister.open()
 */
if (!defined('BASE_URL')) {
    return;
}
if (!empty($GLOBALS['__hh_register_modal_included'])) {
    return;
}
$GLOBALS['__hh_register_modal_included'] = true;

$hh_reg_csrf = function_exists('generateCSRFToken') ? generateCSRFToken() : '';
$hh_reg_api  = rtrim(BASE_URL, '/') . '/register-account';
$hh_login    = rtrim(BASE_URL, '/') . '/login';
$hh_terms    = rtrim(BASE_URL, '/') . '/terms';
$hh_privacy  = rtrim(BASE_URL, '/') . '/privacy';
$hh_google   = rtrim(BASE_URL, '/') . '/google-login?role=client';
?>
<?php include __DIR__ . '/hh-modal-assets.php'; ?>
<div class="hh-reg-root" id="hhRegModal" hidden>
  <button type="button" class="hh-reg-backdrop" data-hh-reg-close aria-label="Close"></button>
  <div class="hh-reg-dialog" role="dialog" aria-modal="true" aria-labelledby="hhRegTitle" tabindex="-1">
    <h2 id="hhRegTitle" class="hh-modal-sr-only">Create account</h2>
    <button type="button" class="hh-reg-close" data-hh-reg-close aria-label="Close">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
    </button>
      <div class="hh-reg-tabs" role="tablist">
        <a href="<?= htmlspecialchars($hh_login) ?>" data-open-login data-hh-reg-close role="tab" aria-selected="false">Sign in</a>
        <a href="<?= htmlspecialchars(BASE_URL) ?>/register" class="is-on" role="tab" aria-selected="true">Create account</a>
      </div>

      <div class="hh-reg-alert" id="hhRegAlert" role="alert">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg>
        <span id="hhRegAlertText"></span>
      </div>

      <form id="hhRegForm" method="post" action="<?= htmlspecialchars($hh_reg_api) ?>" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($hh_reg_csrf) ?>"/>
        <div class="hh-reg-field">
          <label for="hhRegName">Full name</label>
          <input type="text" id="hhRegName" name="name" placeholder="Amina Uwase" autocomplete="name" required/>
        </div>
        <div class="hh-reg-field">
          <label for="hhRegEmail">Email</label>
          <input type="email" id="hhRegEmail" name="email" placeholder="you@example.com" autocomplete="email" required/>
        </div>
        <div class="hh-reg-field">
          <label for="hhRegPhone">Phone / WhatsApp</label>
          <input type="tel" id="hhRegPhone" name="phone" placeholder="+250 7XX XXX XXX" autocomplete="tel" required/>
        </div>
        <div class="hh-reg-row">
          <div class="hh-reg-field">
            <label for="hhRegPass">Password</label>
            <input type="password" id="hhRegPass" name="password" placeholder="Min. 8 characters" autocomplete="new-password" required minlength="8"/>
          </div>
          <div class="hh-reg-field">
            <label for="hhRegPass2">Confirm</label>
            <input type="password" id="hhRegPass2" name="confirm_password" placeholder="Repeat password" autocomplete="new-password" required minlength="8"/>
          </div>
        </div>
        <label class="hh-reg-terms">
          <input type="checkbox" name="terms" value="1" id="hhRegTerms" required/>
          <span>I agree to the <a href="<?= htmlspecialchars($hh_terms) ?>" target="_blank" rel="noopener">Terms</a> and <a href="<?= htmlspecialchars($hh_privacy) ?>" target="_blank" rel="noopener">Privacy Policy</a></span>
        </label>
        <button type="submit" class="hh-reg-submit" id="hhRegSubmit">
          <span>Create account</span>
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
        </button>
      </form>

      <div class="hh-reg-div">or</div>
      <a class="hh-reg-google" href="<?= htmlspecialchars($hh_google) ?>">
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
  if (window.HomeHelpRegister) return;
  var root = document.getElementById('hhRegModal');
  if (!root) return;
  var form = document.getElementById('hhRegForm');
  var alertBox = document.getElementById('hhRegAlert');
  var alertText = document.getElementById('hhRegAlertText');
  var submitBtn = document.getElementById('hhRegSubmit');
  var api = <?= json_encode($hh_reg_api) ?>;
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
  function open(){
    if (window.HomeHelpLogin) HomeHelpLogin.close();
    if (window.HomeHelpBook) HomeHelpBook.close();
    if (window.HomeHelpWorkerLogin) HomeHelpWorkerLogin.close();
    if (window.HomeHelpWorkerRegister) HomeHelpWorkerRegister.close();
    if (window.HomeHelpAdminLogin) HomeHelpAdminLogin.close();
    if (window.HomeHelpStaffLogin) HomeHelpStaffLogin.close();
    lastFocus = document.activeElement;
    root.hidden = false;
    document.body.style.overflow = 'hidden';
    clearError();
    var first = document.getElementById('hhRegName');
    if (first) setTimeout(function(){ first.focus(); }, 40);
  }
  function close(){
    root.hidden = true;
    if (!document.getElementById('hhClientLoginModal') || document.getElementById('hhClientLoginModal').hidden) {
      document.body.style.overflow = '';
    }
    if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus();
  }

  window.HomeHelpRegister = { open: open, close: close };

  root.querySelectorAll('[data-hh-reg-close]').forEach(function(el){
    el.addEventListener('click', close);
  });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && !root.hidden) close();
  });

  document.addEventListener('click', function(e){
    var a = e.target.closest('a[data-open-register]');
    if (!a) return;
    if (a.hasAttribute('data-open-book') || a.hasAttribute('data-book-wizard')) return;
    e.preventDefault();
    open();
    var mob = document.getElementById('mobileMenu');
    var ham = document.getElementById('hamburger');
    if (mob) mob.classList.remove('open');
    if (ham) ham.classList.remove('open');
  });

  try {
    var q = new URLSearchParams(window.location.search);
    var path = window.location.pathname || '';
    if (q.get('register') === '1' || window.location.hash === '#register' || /\/register\/?$/.test(path)) open();
  } catch (err) {}

  form.addEventListener('submit', function(e){
    e.preventDefault();
    clearError();
    var name = document.getElementById('hhRegName');
    var email = document.getElementById('hhRegEmail');
    var phone = document.getElementById('hhRegPhone');
    var pass = document.getElementById('hhRegPass');
    var pass2 = document.getElementById('hhRegPass2');
    var terms = document.getElementById('hhRegTerms');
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
      .then(function(r){ return r.json().then(function(j){ return { ok: r.ok, j: j }; }); })
      .then(function(res){
        if (res.j && res.j.ok) {
          window.location.href = res.j.redirect || '/dashboard';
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
