<?php
/**
 * Admin login modal (administrator accounts only).
 * Open with: data-open-admin-login, or window.HomeHelpAdminLogin.open()
 */
if (!defined('BASE_URL')) {
    return;
}
if (!empty($GLOBALS['__hh_admin_login_modal_included'])) {
    return;
}
$GLOBALS['__hh_admin_login_modal_included'] = true;

$hh_al_csrf  = function_exists('generateCSRFToken') ? generateCSRFToken() : '';
$hh_al_api   = rtrim(BASE_URL, '/') . '/admin-login-api';
$hh_al_reset = rtrim(BASE_URL, '/') . '/reset-password';
$hh_al_next  = (isset($_GET['next']) && is_string($_GET['next'])) ? $_GET['next'] : '';
?>
<?php include __DIR__ . '/hh-modal-assets.php'; ?>
<div class="hh-al-root" id="hhAdminLoginModal" hidden>
  <button type="button" class="hh-al-backdrop" data-hh-al-close aria-label="Close"></button>
  <div class="hh-al-dialog" role="dialog" aria-modal="true" aria-labelledby="hhAlTitle" tabindex="-1">
    <button type="button" class="hh-al-close" data-hh-al-close aria-label="Close">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
    </button>

    <header class="hh-sheet-head">
      <h2 id="hhAlTitle">Sign in</h2>
    </header>

    <div class="hh-al-alert" id="hhAlAlert" role="alert"><span id="hhAlAlertText"></span></div>

    <form id="hhAlForm" method="post" action="<?= htmlspecialchars($hh_al_api) ?>" novalidate>
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($hh_al_csrf) ?>"/>
      <input type="hidden" name="portal" value="admin"/>
      <?php if ($hh_al_next !== ''): ?><input type="hidden" name="next" value="<?= htmlspecialchars($hh_al_next) ?>"/><?php endif; ?>
      <div class="hh-al-field">
        <label for="hhAlEmail">Email</label>
        <input type="email" id="hhAlEmail" name="email" placeholder="admin@homehelp.rw" autocomplete="username" required/>
      </div>
      <div class="hh-al-field">
        <label for="hhAlPass">Password</label>
        <div class="wrap">
          <input type="password" id="hhAlPass" name="password" placeholder="Password" autocomplete="current-password" required style="padding-right:40px"/>
          <button type="button" class="hh-al-eye" id="hhAlEye" aria-label="Show password">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
      </div>
      <div class="hh-al-meta">
        <label><input type="checkbox" name="remember" value="1"/> Remember me</label>
        <a href="<?= htmlspecialchars($hh_al_reset) ?>">Forgot password?</a>
      </div>
      <button type="submit" class="hh-al-submit" id="hhAlSubmit">
        <span>Continue</span>
      </button>
    </form>

    <p class="hh-sheet-foot">Team agent? <a href="<?= htmlspecialchars(BASE_URL) ?>/staff-login" data-open-staff-login data-hh-al-close>Team sign in</a></p>
  </div>
</div>

<script>
(function(){
  if (window.HomeHelpAdminLogin) return;
  var root = document.getElementById('hhAdminLoginModal');
  if (!root) return;
  var form = document.getElementById('hhAlForm');
  var alertBox = document.getElementById('hhAlAlert');
  var alertText = document.getElementById('hhAlAlertText');
  var submitBtn = document.getElementById('hhAlSubmit');
  var api = <?= json_encode($hh_al_api) ?>;
  var lastFocus = null;
  var labelIdle = 'Continue';

  function showError(msg){
    alertText.textContent = msg || 'Something went wrong.';
    alertBox.classList.add('is-on');
  }
  function clearError(){
    alertBox.classList.remove('is-on');
    alertText.textContent = '';
    form.querySelectorAll('input.is-bad').forEach(function(el){ el.classList.remove('is-bad'); });
  }
  function closeOthers(){
    if (window.HomeHelpStaffLogin) HomeHelpStaffLogin.close();
    if (window.HomeHelpLogin) HomeHelpLogin.close();
    if (window.HomeHelpRegister) HomeHelpRegister.close();
    if (window.HomeHelpBook) HomeHelpBook.close();
    if (window.HomeHelpWorkerLogin) HomeHelpWorkerLogin.close();
    if (window.HomeHelpWorkerRegister) HomeHelpWorkerRegister.close();
  }
  function open(){
    closeOthers();
    lastFocus = document.activeElement;
    root.hidden = false;
    document.body.style.overflow = 'hidden';
    clearError();
    var first = document.getElementById('hhAlEmail');
    if (first) setTimeout(function(){ first.focus(); }, 40);
  }
  function close(){
    root.hidden = true;
    document.body.style.overflow = '';
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  window.HomeHelpAdminLogin = { open: open, close: close };

  root.querySelectorAll('[data-hh-al-close]').forEach(function(el){
    el.addEventListener('click', close);
  });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && !root.hidden) close();
  });

  var eye = document.getElementById('hhAlEye');
  var pw = document.getElementById('hhAlPass');
  if (eye && pw) {
    eye.addEventListener('click', function(){
      var show = pw.type === 'password';
      pw.type = show ? 'text' : 'password';
      eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  }

  document.addEventListener('click', function(e){
    var a = e.target.closest('a[data-open-admin-login], a[href="/admin-login"], a[href$="/admin-login"]');
    if (!a) return;
    var href = (a.getAttribute('href') || '').split('?')[0].split('#')[0];
    if (!a.hasAttribute('data-open-admin-login') && !/\/admin-login\/?$/.test(href)) return;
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
    if (q.get('admin-login') === '1' || window.location.hash === '#admin-login' || /\/admin-login\/?$/.test(path)) open();
  } catch (err) {}

  form.addEventListener('submit', function(e){
    e.preventDefault();
    clearError();
    var email = document.getElementById('hhAlEmail');
    var pass = document.getElementById('hhAlPass');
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
          window.location.href = res.j.redirect || '/admin';
          return;
        }
        showError((res.j && res.j.error) || 'Could not sign in.');
        submitBtn.disabled = false;
        submitBtn.querySelector('span').textContent = labelIdle;
      })
      .catch(function(){
        showError('Network error. Please try again.');
        submitBtn.disabled = false;
        submitBtn.querySelector('span').textContent = labelIdle;
      });
  });
})();
</script>
