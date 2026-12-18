<?php
/**
 * In-page hire / book modal. Include once before </body>.
 * Open with: data-open-book or data-book-wizard, or window.HomeHelpBook.open()
 */
if (!defined('BASE_URL') || !isset($conn)) {
    return;
}
if (!empty($GLOBALS['__hh_book_modal_included'])) {
    return;
}
$GLOBALS['__hh_book_modal_included'] = true;

$hh_book_services = [];
if ($conn) {
    $svc_res = @$conn->query("
        SELECT id, name FROM services WHERE status='active' ORDER BY sort_order ASC, id ASC
    ");
    $hh_book_services = $svc_res ? $svc_res->fetch_all(MYSQLI_ASSOC) : [];
}
if (!$hh_book_services) {
    $hh_book_services = [
        ['id' => 6, 'name' => 'Cleaning'],
        ['id' => 7, 'name' => 'Housekeeping'],
        ['id' => 9, 'name' => 'Chefs'],
    ];
}

$hh_book_icons = [
    6 => 'sparkles', 7 => 'house', 9 => 'chef-hat',
];
function hh_book_icon($sv) {
    global $hh_book_icons;
    if (isset($hh_book_icons[(int)$sv['id']])) return $hh_book_icons[(int)$sv['id']];
    $n = strtolower($sv['name'] ?? '');
    if (str_contains($n, 'clean')) return 'sparkles';
    if (str_contains($n, 'chef') || str_contains($n, 'cook')) return 'chef-hat';
    if (str_contains($n, 'nanny') || str_contains($n, 'baby')) return 'baby';
    if (str_contains($n, 'care')) return 'heart-pulse';
    return 'house';
}
function hh_book_label($sv): string {
    $n = trim((string)($sv['name'] ?? ''));
    $map = [
        'home cleaning' => 'Cleaning',
        'home chef' => 'Chefs',
        'home chefs' => 'Chefs',
        'cook' => 'Chefs',
        'cooks' => 'Chefs',
    ];
    $key = strtolower($n);
    return $map[$key] ?? $n;
}

$hh_book_csrf  = function_exists('generateCSRFToken') ? generateCSRFToken() : '';
$hh_book_logo  = rtrim(BASE_URL, '/') . '/Image/homehelp-logo.png';
$hh_book_api   = rtrim(BASE_URL, '/') . '/book-request';
$hh_book_login = rtrim(BASE_URL, '/') . '/login';
$hh_book_logged = isLoggedIn() && (($_SESSION['user_role'] ?? '') === 'client');
$hh_book_name  = $hh_book_logged ? ($_SESSION['user_name'] ?? '') : '';
?>
<?php include __DIR__ . '/hh-modal-assets.php'; ?>
<div class="hh-book-root" id="hhBookModal" hidden>
  <button type="button" class="hh-book-backdrop" data-hh-book-close aria-label="Close"></button>
  <div class="hh-book-dialog" role="dialog" aria-modal="true" aria-labelledby="hhBookTitle" tabindex="-1">
    <button type="button" class="hh-book-close" data-hh-book-close aria-label="Close">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
    </button>
    <a href="<?= htmlspecialchars(BASE_URL) ?>/" class="hh-book-brand" aria-label="Home Help">
      <img src="<?= htmlspecialchars($hh_book_logo) ?>" alt="Home Help"/>
    </a>
    <header class="hh-book-head">
      <h2 id="hhBookTitle">Book help</h2>
      <p class="hh-book-sub">Tell us what you need. We’ll match you.<?php if (!$hh_book_logged): ?> Have an account? <a href="<?= htmlspecialchars($hh_book_login) ?>" data-open-login>Sign in</a><?php else: ?> Signed in as <?= htmlspecialchars($hh_book_name) ?><?php endif; ?></p>
      <div class="hh-book-steps" aria-hidden="true">
        <span class="on" data-hh-step-bar="1"></span>
        <span data-hh-step-bar="2"></span>
        <span data-hh-step-bar="3"></span>
      </div>
    </header>

    <div class="hh-book-alert" id="hhBookAlert" role="alert"><span id="hhBookAlertText"></span></div>

    <form id="hhBookForm" novalidate>
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($hh_book_csrf) ?>"/>

      <div class="hh-book-pane on" data-hh-pane="1">
        <p class="hh-book-q">Which services do you need?</p>
        <p class="hh-book-hint">Select one or more.</p>
        <div class="hh-book-svc">
          <?php foreach ($hh_book_services as $sv): ?>
          <label>
            <input type="checkbox" name="service_ids[]" value="<?= (int)$sv['id'] ?>" data-hh-svc="<?= (int)$sv['id'] ?>"/>
            <div class="box">
              <i data-lucide="<?= htmlspecialchars(hh_book_icon($sv)) ?>"></i>
              <span><?= htmlspecialchars(hh_book_label($sv)) ?></span>
            </div>
          </label>
          <?php endforeach; ?>
        </div>
        <p class="hh-book-q">How often?</p>
        <p class="hh-book-hint">Pick the schedule that fits.</p>
        <div class="hh-book-freq">
          <label><input type="radio" name="frequency" value="3 days/week"/><span class="chip">3 days / week</span></label>
          <label><input type="radio" name="frequency" value="5 days/week"/><span class="chip">5 days / week</span></label>
          <label><input type="radio" name="frequency" value="6 days/week"/><span class="chip">6 days / week</span></label>
          <label><input type="radio" name="frequency" value="Temporary Work"/><span class="chip">Temporary</span></label>
        </div>
        <div class="hh-book-field" id="hhBookTempDays" hidden>
          <label for="hhBookDuration">Number of days</label>
          <input type="number" id="hhBookDuration" name="duration" min="1" placeholder="e.g. 5"/>
        </div>
        <div class="hh-book-nav">
          <button type="button" class="hh-book-next" data-hh-next="1">Continue
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
          </button>
        </div>
      </div>

      <div class="hh-book-pane" data-hh-pane="2">
        <p class="hh-book-q">A few details</p>
        <p class="hh-book-hint">Optional — helps us match better.</p>
        <div class="hh-book-field">
          <label for="hhBookRooms">Number of rooms</label>
          <input type="number" id="hhBookRooms" name="rooms" min="0" placeholder="e.g. 3"/>
        </div>
        <div class="hh-book-checks">
          <label><input type="checkbox" name="outdoor_areas" value="1"/> Outdoor areas</label>
          <label><input type="checkbox" name="has_car" value="1"/> Car washing</label>
          <label><input type="checkbox" name="has_pool" value="1"/> Pool</label>
          <label><input type="checkbox" name="dish_washing" value="1"/> Dish washing</label>
          <label><input type="checkbox" name="has_pets" value="1"/> Pets</label>
          <label><input type="checkbox" name="laundry" value="1"/> Laundry</label>
          <label><input type="checkbox" name="live_out" value="1"/> Live out</label>
          <label><input type="checkbox" name="live_in" value="1"/> Live in</label>
        </div>
        <div class="hh-book-chef" id="hhBookChef">
          <div class="hh-book-field" style="margin-bottom:10px">
            <label for="hhBookChefType">Chef type</label>
            <select id="hhBookChefType" name="chef_type" data-glass>
              <option value="">Select…</option>
              <option value="home">Home cook</option>
              <option value="events">Events</option>
            </select>
          </div>
          <div class="hh-book-field" style="margin-bottom:0">
            <label for="hhBookPeople">Number of people</label>
            <input type="number" id="hhBookPeople" name="num_people" min="1" placeholder="e.g. 4"/>
          </div>
        </div>
        <p class="hh-book-q" style="margin-top:4px">Languages</p>
        <div class="hh-book-langs">
          <?php foreach (['English','French','Swahili','Kinyarwanda'] as $lang): ?>
          <label><input type="checkbox" name="languages[]" value="<?= $lang ?>"/><span class="pill"><?= $lang ?></span></label>
          <?php endforeach; ?>
        </div>
        <div class="hh-book-nav">
          <button type="button" class="hh-book-back" data-hh-back="2">Back</button>
          <button type="button" class="hh-book-next" data-hh-next="2">Continue
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
          </button>
        </div>
      </div>

      <div class="hh-book-pane" data-hh-pane="3">
        <p class="hh-book-q"><?= $hh_book_logged ? 'Confirm & submit' : 'Your details' ?></p>
        <p class="hh-book-hint"><?= $hh_book_logged ? 'We’ll review your request and email a quote.' : 'Create your account and submit the request.' ?></p>
        <?php if ($hh_book_logged): ?>
          <input type="hidden" name="name" value="<?= htmlspecialchars($hh_book_name) ?>"/>
        <?php else: ?>
        <div class="hh-book-row">
          <div class="hh-book-field">
            <label for="hhBookName">Full name</label>
            <input type="text" id="hhBookName" name="name" placeholder="Amina Uwase" autocomplete="name" required/>
          </div>
          <div class="hh-book-field">
            <label for="hhBookPhone">Phone / WhatsApp</label>
            <input type="tel" id="hhBookPhone" name="phone" placeholder="+250 7XX XXX XXX" autocomplete="tel" required/>
          </div>
        </div>
        <div class="hh-book-row">
          <div class="hh-book-field">
            <label for="hhBookEmail">Email</label>
            <input type="email" id="hhBookEmail" name="email" placeholder="you@example.com" autocomplete="email" required/>
          </div>
          <div class="hh-book-field">
            <label for="hhBookNb">Neighbourhood</label>
            <input type="text" id="hhBookNb" name="neighbourhood" placeholder="e.g. Kicukiro"/>
          </div>
        </div>
        <div class="hh-book-row">
          <div class="hh-book-field">
            <label for="hhBookPass">Password</label>
            <input type="password" id="hhBookPass" name="password" placeholder="Min. 8 characters" autocomplete="new-password" required minlength="8"/>
          </div>
          <div class="hh-book-field">
            <label for="hhBookPass2">Confirm</label>
            <input type="password" id="hhBookPass2" name="confirm_password" placeholder="Repeat password" autocomplete="new-password" required minlength="8"/>
          </div>
        </div>
        <?php endif; ?>
        <?php if ($hh_book_logged): ?>
        <div class="hh-book-field">
          <label for="hhBookNb2">Neighbourhood</label>
          <input type="text" id="hhBookNb2" name="neighbourhood" placeholder="e.g. Kicukiro"/>
        </div>
        <?php endif; ?>
        <p class="hh-book-note">No payment now. Our team reviews your request and sends a proposed invoice by email.</p>
        <div class="hh-book-nav">
          <button type="button" class="hh-book-back" data-hh-back="3">Back</button>
          <button type="submit" class="hh-book-next" id="hhBookSubmit"><span>Submit request</span>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
(function(){
  if (window.HomeHelpBook) return;
  var root = document.getElementById('hhBookModal');
  if (!root) return;
  var form = document.getElementById('hhBookForm');
  var alertBox = document.getElementById('hhBookAlert');
  var alertText = document.getElementById('hhBookAlertText');
  var submitBtn = document.getElementById('hhBookSubmit');
  var api = <?= json_encode($hh_book_api) ?>;
  var loggedIn = <?= $hh_book_logged ? 'true' : 'false' ?>;
  var step = 1;
  var lastFocus = null;

  function showError(msg){
    alertText.textContent = msg || 'Something went wrong.';
    alertBox.classList.add('is-on');
    root.querySelector('.hh-book-dialog').scrollTop = 0;
  }
  function clearError(){ alertBox.classList.remove('is-on'); alertText.textContent = ''; }

  function goStep(n){
    step = n;
    root.querySelectorAll('[data-hh-pane]').forEach(function(p){
      p.classList.toggle('on', Number(p.getAttribute('data-hh-pane')) === n);
    });
    root.querySelectorAll('[data-hh-step-bar]').forEach(function(b){
      b.classList.toggle('on', Number(b.getAttribute('data-hh-step-bar')) <= n);
    });
    clearError();
    root.querySelector('.hh-book-dialog').scrollTop = 0;
    if (window.lucide) lucide.createIcons();
  }

  function syncChef(){
    var chefOn = !!root.querySelector('[data-hh-svc="9"]:checked');
    document.getElementById('hhBookChef').classList.toggle('on', chefOn);
  }

  function preselectService(serviceId){
    root.querySelectorAll('[data-hh-svc]').forEach(function(chk){
      chk.checked = false;
    });
    if (!serviceId) return;
    var target = root.querySelector('[data-hh-svc="' + String(serviceId) + '"]');
    if (target) target.checked = true;
  }

  function open(opts){
    opts = opts || {};
    if (window.HomeHelpLogin) HomeHelpLogin.close();
    if (window.HomeHelpRegister) HomeHelpRegister.close();
    if (window.HomeHelpWorkerLogin) HomeHelpWorkerLogin.close();
    if (window.HomeHelpWorkerRegister) HomeHelpWorkerRegister.close();
    if (window.HomeHelpAdminLogin) HomeHelpAdminLogin.close();
    if (window.HomeHelpStaffLogin) HomeHelpStaffLogin.close();
    lastFocus = document.activeElement;
    root.hidden = false;
    document.body.style.overflow = 'hidden';
    goStep(1);
    if (opts.serviceId) preselectService(opts.serviceId);
    else preselectService(null);
    syncChef();
    if (window.lucide) lucide.createIcons();
  }
  function close(){
    root.hidden = true;
    document.body.style.overflow = '';
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  window.HomeHelpBook = { open: open, close: close };

  root.querySelectorAll('[data-hh-book-close]').forEach(function(el){
    el.addEventListener('click', close);
  });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && !root.hidden) close();
  });

  root.querySelectorAll('[data-hh-svc]').forEach(function(chk){
    chk.addEventListener('change', syncChef);
  });
  root.querySelectorAll('input[name="frequency"]').forEach(function(r){
    r.addEventListener('change', function(){
      document.getElementById('hhBookTempDays').hidden = r.value !== 'Temporary Work' || !r.checked;
    });
  });

  root.querySelectorAll('[data-hh-next]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var from = Number(btn.getAttribute('data-hh-next'));
      if (from === 1) {
        if (!root.querySelectorAll('[data-hh-svc]:checked').length) {
          showError('Please select at least one service.'); return;
        }
        if (!root.querySelector('input[name="frequency"]:checked')) {
          showError('Please choose how often you need help.'); return;
        }
        goStep(2); return;
      }
      if (from === 2) goStep(3);
    });
  });
  root.querySelectorAll('[data-hh-back]').forEach(function(btn){
    btn.addEventListener('click', function(){
      goStep(Number(btn.getAttribute('data-hh-back')) - 1);
    });
  });

  document.addEventListener('click', function(e){
    var a = e.target.closest('a[data-open-book], a[data-book-wizard], button[data-open-book], [data-open-book]');
    if (!a) return;
    if (a.tagName === 'A' || a.hasAttribute('data-open-book') || a.hasAttribute('data-book-wizard')) {
      e.preventDefault();
    }
    var sid = a.getAttribute('data-book-service') || '';
    open(sid ? { serviceId: sid } : {});
    var mob = document.getElementById('mobileMenu');
    var ham = document.getElementById('hamburger');
    if (mob) mob.classList.remove('open');
    if (ham) ham.classList.remove('open');
  });

  try {
    var q = new URLSearchParams(window.location.search);
    if (q.get('book') === '1' || window.location.hash === '#book') open();
  } catch (err) {}

  form.addEventListener('submit', function(e){
    e.preventDefault();
    clearError();
    if (!loggedIn) {
      var name = document.getElementById('hhBookName');
      var phone = document.getElementById('hhBookPhone');
      var email = document.getElementById('hhBookEmail');
      var pass = document.getElementById('hhBookPass');
      var pass2 = document.getElementById('hhBookPass2');
      var bad = false;
      [name, phone, email, pass, pass2].forEach(function(el){
        if (!el || !el.value.trim()) { if (el) el.classList.add('is-bad'); bad = true; }
        else el.classList.remove('is-bad');
      });
      if (email && email.value && !/\S+@\S+\.\S+/.test(email.value)) { email.classList.add('is-bad'); bad = true; }
      if (pass && pass.value.length < 8) { pass.classList.add('is-bad'); bad = true; }
      if (pass && pass2 && pass.value !== pass2.value) { pass2.classList.add('is-bad'); bad = true; }
      if (bad) { showError('Please check the highlighted fields.'); return; }
    }

    var fd = new FormData(form);
    submitBtn.disabled = true;
    submitBtn.querySelector('span').textContent = 'Submitting…';

    fetch(api, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function(r){ return r.json().then(function(j){ return { j: j }; }); })
      .then(function(res){
        if (res.j && res.j.ok) {
          window.location.href = res.j.redirect || '/dashboard';
          return;
        }
        showError((res.j && res.j.error) || 'Could not submit request.');
        submitBtn.disabled = false;
        submitBtn.querySelector('span').textContent = 'Submit request';
      })
      .catch(function(){
        showError('Network error. Please try again.');
        submitBtn.disabled = false;
        submitBtn.querySelector('span').textContent = 'Submit request';
      });
  });
})();
</script>
