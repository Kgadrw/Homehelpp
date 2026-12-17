<?php
/**
 * In-page hiring (client) login modal.
 * Open with: data-open-login, or window.HomeHelpLogin.open()
 */
if (!defined('BASE_URL')) {
    return;
}
if (!empty($GLOBALS['__hh_client_login_modal_included'])) {
    return;
}
$GLOBALS['__hh_client_login_modal_included'] = true;

$hh_cl_csrf   = function_exists('generateCSRFToken') ? generateCSRFToken() : '';
$hh_cl_api    = rtrim(BASE_URL, '/') . '/client-login-api';
$hh_cl_reset  = rtrim(BASE_URL, '/') . '/reset-password';
$hh_cl_google = rtrim(BASE_URL, '/') . '/google-login?role=client';
$hh_cl_reg    = rtrim(BASE_URL, '/') . '/register';
$hh_cl_next   = (isset($_GET['next']) && is_string($_GET['next'])) ? $_GET['next'] : '';
?>
<?php include __DIR__ . '/hh-modal-assets.php'; ?>
<div class="hh-cl-root" id="hhClientLoginModal" hidden>
  <button type="button" class="hh-cl-backdrop" data-hh-cl-close aria-label="Close"></button>
  <div class="hh-cl-dialog" role="dialog" aria-modal="true" aria-labelledby="hhClTitle" tabindex="-1">
    <h2 id="hhClTitle" class="hh-modal-sr-only">Sign in</h2>
    <button type="button" class="hh-cl-close" data-hh-cl-close aria-label="Close">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
    </button>
      <div class="hh-cl-tabs" role="tablist">
        <a href="<?= htmlspecialchars(BASE_URL) ?>/login" class="is-on" role="tab" aria-selected="true">Sign in</a>
        <a href="<?= htmlspecialchars($hh_cl_reg) ?>" data-open-register data-hh-cl-close role="tab" aria-selected="false">Create account</a>
      </div>

      <div class="hh-cl-alert" id="hhClAlert" role="alert"><span id="hhClAlertText"></span></div>

      <form id="hhClForm" method="post" action="<?= htmlspecialchars($hh_cl_api) ?>" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($hh_cl_csrf) ?>"/>
        <?php if ($hh_cl_next !== ''): ?><input type="hidden" name="next" value="<?= htmlspecialchars($hh_cl_next) ?>"/><?php endif; ?>
        <div class="hh-cl-field">
          <label for="hhClEmail">Email</label>
          <input type="email" id="hhClEmail" name="email" placeholder="you@example.com" autocomplete="email" required/>
        </div>
        <div class="hh-cl-field">
          <label for="hhClPass">Password</label>
          <div class="wrap">
            <input type="password" id="hhClPass" name="password" placeholder="Your password" autocomplete="current-password" required style="padding-right:40px"/>
            <button type="button" class="hh-cl-eye" id="hhClEye" aria-label="Show password">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
        <div class="hh-cl-meta">
          <label><input type="checkbox" name="remember" value="1"/> Remember me</label>
          <a href="<?= htmlspecialchars($hh_cl_reset) ?>">Forgot password?</a>
        </div>
        <button type="submit" class="hh-cl-submit" id="hhClSubmit">
          <span>Sign in</span>
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
        </button>
      </form>

      <div class="hh-cl-div">or</div>
      <a class="hh-cl-google" href="<?= htmlspecialchars($hh_cl_google) ?>">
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
  if (window.HomeHelpLogin) return;
  var root = document.getElementById('hhClientLoginModal');
  if (!root) return;
  var form = document.getElementById('hhClForm');
  var alertBox = document.getElementById('hhClAlert');
  var alertText = document.getElementById('hhClAlertText');
  var submitBtn = document.getElementById('hhClSubmit');
  var api = <?= json_encode($hh_cl_api) ?>;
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
    if (window.HomeHelpRegister) HomeHelpRegister.close();
    if (window.HomeHelpBook) HomeHelpBook.close();
    if (window.HomeHelpWorkerLogin) HomeHelpWorkerLogin.close();
    if (window.HomeHelpWorkerRegister) HomeHelpWorkerRegister.close();
    if (window.HomeHelpAdminLogin) HomeHelpAdminLogin.close();
    if (window.HomeHelpStaffLogin) HomeHelpStaffLogin.close();
    lastFocus = document.activeElement;
    root.hidden = false;
    document.body.style.overflow = 'hidden';
    clearError();
    var first = document.getElementById('hhClEmail');
    if (first) setTimeout(function(){ first.focus(); }, 40);
  }
  function close(){
    root.hidden = true;
    document.body.style.overflow = '';
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  window.HomeHelpLogin = { open: open, close: close };

  root.querySelectorAll('[data-hh-cl-close]').forEach(function(el){
    el.addEventListener('click', function(){
      close();
    });
  });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && !root.hidden) close();
  });

  var eye = document.getElementById('hhClEye');
  var pw = document.getElementById('hhClPass');
  if (eye && pw) {
    eye.addEventListener('click', function(){
      var show = pw.type === 'password';
      pw.type = show ? 'text' : 'password';
      eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  }

  document.addEventListener('click', function(e){
    var a = e.target.closest('a[data-open-login], a[href="/login"], a[href$="/login"]');
    if (!a) return;
    if (a.hasAttribute('data-open-worker-login') || a.hasAttribute('data-open-worker-register') || a.hasAttribute('data-open-register') || a.hasAttribute('data-open-admin-login') || a.hasAttribute('data-open-staff-login') || a.hasAttribute('data-open-book') || a.hasAttribute('data-book-wizard')) return;
    var href = (a.getAttribute('href') || '').split('?')[0].split('#')[0];
    if (!a.hasAttribute('data-open-login') && !/\/login\/?$/.test(href)) return;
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
    if (q.get('login') === '1' || window.location.hash === '#login') open();
    if (q.get('register') === '1' || window.location.hash === '#register') {
      if (window.HomeHelpRegister) HomeHelpRegister.open();
    } else if (/\/login\/?$/.test(path)) {
      open();
    }
  } catch (err) {}

  form.addEventListener('submit', function(e){
    e.preventDefault();
    clearError();
    var email = document.getElementById('hhClEmail');
    var pass = document.getElementById('hhClPass');
    var bad = false;
    if (!email.value.trim() || !/\S+@\S+\.\S+/.test(email.value)) { email.classList.add('is-bad'); bad = true; }
    if (!pass.value) { pass.classList.add('is-bad'); bad = true; }
    if (bad) { showError('Please check your email and password.'); return; }

    var fd = new FormData(form);
    submitBtn.disabled = true;
    submitBtn.querySelector('span').textContent = 'Signing in…';

    fetch(api, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function(r){ return r.json().then(function(j){ return { j: j }; }); })
      .then(function(res){
        if (res.j && res.j.ok) {
          window.location.href = res.j.redirect || '/dashboard';
          return;
        }
        showError((res.j && res.j.error) || 'Could not sign in.');
        submitBtn.disabled = false;
        submitBtn.querySelector('span').textContent = 'Sign in';
      })
      .catch(function(){
        showError('Network error. Please try again.');
        submitBtn.disabled = false;
        submitBtn.querySelector('span').textContent = 'Sign in';
      });
  });
})();
</script>
