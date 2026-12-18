<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

requireRole('client');

$user_id   = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];

// ── FETCH LOGGED-IN USER PROFILE ──────────────────────────────
$ustmt = $conn->prepare("SELECT name, email, phone FROM users WHERE id = ? LIMIT 1");
$ustmt->bind_param('i', $user_id);
$ustmt->execute();
$profile = $ustmt->get_result()->fetch_assoc();
$p_name  = $profile['name']  ?? $user_name;
$p_email = $profile['email'] ?? '';
$p_phone = $profile['phone'] ?? '';

// ── FETCH SERVICES & FEES ─────────────────────────────────────
$services = $conn->query("
    SELECT id, name, icon FROM services
    WHERE status = 'active'
    ORDER BY sort_order ASC, id ASC
")->fetch_all(MYSQLI_ASSOC);

$fees_raw = $conn->query("SELECT * FROM service_fees")->fetch_all(MYSQLI_ASSOC);
$fees = [];
foreach ($fees_raw as $f) {
    $fees[$f['service_id']][$f['fee_key']] = $f['amount'];
}

// ── BOOKING HANDLER ───────────────────────────────────────────
$booking_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['wizard_submit'])) {
    verifyCSRF();

    $selected_ids          = array_map('intval', $_POST['service_ids'] ?? []);
    $selected_services_str = implode(',', $selected_ids);

    $rooms         = (int)($_POST['rooms']        ?? 0);
    $outdoor_areas = isset($_POST['outdoor_areas']) ? 1 : 0;
    $has_car       = isset($_POST['has_car'])       ? 1 : 0;
    $has_pool      = isset($_POST['has_pool'])      ? 1 : 0;
    $dish_washing  = isset($_POST['dish_washing'])  ? 1 : 0;
    $has_pets      = isset($_POST['has_pets'])      ? 1 : 0;
    $laundry       = isset($_POST['laundry'])       ? 1 : 0;
    $chef_type     = sanitize($_POST['chef_type']   ?? '');
    $num_people    = (int)($_POST['num_people']     ?? 0);
    $num_adults    = (int)($_POST['num_adults']     ?? 0);
    $needs_menu    = (int)($_POST['needs_menu']     ?? 0);
    $frequency     = sanitize($_POST['frequency']   ?? '');
    $duration      = sanitize($_POST['duration']    ?? '');
    $languages     = implode(',', $_POST['languages'] ?? []);
    $live_in       = isset($_POST['live_in'])  ? 1 : 0;
    $live_out      = isset($_POST['live_out']) ? 1 : 0;
    $living_area   = sanitize($_POST['living_area'] ?? '');
    $neighbourhood = sanitize($_POST['neighbourhood'] ?? '');
    $location      = $neighbourhood ?: 'Not specified';
    $district      = 'Not specified';
    $start_date    = date('Y-m-d');
    $budget        = '';
    $name          = $p_name;
    $phone         = $p_phone;
    $email         = $p_email;

    if (empty($selected_ids)) {
        $booking_error = 'Please select at least one service.';
    } elseif (!$frequency) {
        $booking_error = 'Please select how often you need the service.';
    } else {
        // ── CALCULATE PRICE ───────────────────────────────────
        $calculated_price = 0.0;
        foreach ($selected_ids as $sid) {
            $f = $fees[$sid] ?? [];
            if ($sid == 6 || $sid == 7) {
                $calculated_price += (float)($f['base']     ?? 0);
                $calculated_price += (float)($f['per_room'] ?? 0) * max(1, $rooms);
                if ($outdoor_areas) $calculated_price += (float)($f['outdoor'] ?? 0);
                if ($has_car)       $calculated_price += (float)($f['car']     ?? 0);
                if ($has_pool)      $calculated_price += (float)($f['pool']    ?? 0);
                if ($dish_washing)  $calculated_price += (float)($f['dishes']  ?? 0);
                if ($has_pets)      $calculated_price += (float)($f['pets']    ?? 0);
                if ($sid == 7 && $laundry) $calculated_price += (float)($f['laundry'] ?? 0);
            }
            if ($sid == 9) {
                if ($chef_type === 'events') {
                    $calculated_price += (float)($f['event_base'] ?? 0);
                    $calculated_price += (float)($f['per_person'] ?? 0) * max(1, $num_people);
                    if ($needs_menu) $calculated_price += (float)($f['menu'] ?? 0);
                } else {
                    $calculated_price += (float)($f['home_base']       ?? 0);
                    $calculated_price += (float)($f['home_per_person'] ?? 0) * max(1, $num_people);
                }
            }
        }
        if ($calculated_price > 0) {
            $calculated_price = max(50000.0, $calculated_price);
        }

        // ── SERVICE NAMES ─────────────────────────────────────
        $svc_names = [];
        foreach ($services as $sv) {
            if (in_array($sv['id'], $selected_ids)) $svc_names[] = $sv['name'];
        }
        $service_name = implode(' + ', $svc_names);

        // ── INSERT BOOKINGS ───────────────────────────────────
        $insert_ok = true;
        foreach ($selected_ids as $sid) {
            $pending = 'pending';
            $reqs    = '';
            $bstmt = $conn->prepare("
                INSERT INTO bookings
                    (client_id, service_id, location, district, neighbourhood,
                     start_date, duration, frequency, requirements,
                     rooms, outdoor_areas, has_car, has_pool, dish_washing,
                     has_pets, laundry, chef_type, num_people, num_adults,
                     needs_menu, languages, live_in, live_out, living_area,
                     calculated_price, selected_services, budget, status)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ");
            $bstmt->bind_param(
                'iisssssssiiiiiiisiiisiisdsss',
                $user_id, $sid, $location, $district, $neighbourhood,
                $start_date, $duration, $frequency, $reqs,
                $rooms, $outdoor_areas, $has_car, $has_pool, $dish_washing,
                $has_pets, $laundry, $chef_type, $num_people, $num_adults,
                $needs_menu, $languages, $live_in, $live_out, $living_area,
                $calculated_price, $selected_services_str, $budget, $pending
            );
            if (!$bstmt->execute()) {
                $booking_error = 'Booking save failed: ' . $bstmt->error;
                $insert_ok = false;
                break;
            }
        }

        if ($insert_ok) {
            // ── NOTIFICATIONS ─────────────────────────────────
            $admin = $conn->query("SELECT id FROM users WHERE role='admin' LIMIT 1")->fetch_assoc();
            if ($admin) {
                logNotification($admin['id'], 'new_booking',
                    "New booking from {$name} for {$service_name}.");
            }
            logNotification($user_id, 'booking_submitted',
                'Your booking has been submitted! Our team will review it shortly.');

            // ── EMAIL NOTIFICATION ────────────────────────────
            require_once __DIR__ . '/../includes/mailer.php';
            $email_data = [
                'service_name'     => $service_name,
                'user_name'        => $name,
                'phone'            => $phone,
                'email'            => $email,
                'neighbourhood'    => $neighbourhood,
                'frequency'        => $frequency,
                'languages'        => $languages,
                'rooms'            => $rooms,
                'chef_type'        => $chef_type,
                'num_people'       => $num_people,
                'live_in'          => $live_in,
                'live_out'         => $live_out,
                'living_area'      => $living_area,
                'calculated_price' => $calculated_price,
            ];
            try {
                $admin_sent = sendBookingEmail(
                    ['bookings@homehelp.rw', 'homehelpservicerw@gmail.com'],
                    'New Booking - Home Help Rwanda',
                    buildBookingEmailHTML($email_data)
                );
                if (!$admin_sent) {
                    error_log('[Booking] Admin new-booking email failed for user_id=' . $user_id);
                }
                $booking_id = (int)$conn->insert_id;
                if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $client_sent = sendBookingEmail(
                        $email,
                        'We received your HomeHelp Rwanda booking request',
                        buildReviewEmailHTML([
                            'client_name'  => $name,
                            'service_name' => $service_name,
                            'booking_id'   => $booking_id ?: '',
                        ])
                    );
                    if (!$client_sent) {
                        error_log('[Booking] Client confirmation email failed to ' . $email);
                    }
                }
            } catch (Throwable $e) {
                error_log('[Booking] Email failed: ' . $e->getMessage());
            }

            // ── REDIRECT WITH SUCCESS ─────────────────────────
            $_SESSION['booking_success'] = true;
            redirect(BASE_URL . '/dashboard');
        }
    }
}

$fees_json     = json_encode($fees);
$services_json = json_encode(array_column($services, 'name', 'id'));

// Total steps for logged-in user = 5 (no account creation step)
$TOTAL_STEPS = 5;

// Map a service name to a Lucide icon (display only)
if (!function_exists('svc_lucide_icon')) {
    function svc_lucide_icon($name) {
        $n = strtolower((string)$name);
        $map = [
            'chef' => 'chef-hat', 'cook' => 'chef-hat',
            'nanny' => 'baby', 'child' => 'baby',
            'care' => 'heart-handshake',
            'office' => 'building-2',
            'garden' => 'flower-2',
            'clean' => 'sparkles',
            'house' => 'house', 'home' => 'house',
        ];
        foreach ($map as $k => $icon) {
            if (strpos($n, $k) !== false) return $icon;
        }
        return 'briefcase';
    }
}

$page_title = 'Book a Service';
include __DIR__ . '/../includes/dash-head.php';
$ico_tones = ['', 'green', 'amber', 'violet', 'pink', 'teal'];
?>
</head>
<body>
<?php
$dash_role  = 'client';
$dash_page  = 'book';
$page_heading = 'Book a Service';
$user_name  = $_SESSION['user_name'];
include __DIR__ . '/../includes/dash-sidebar.php';
?>

<div class="bs-page">
  <header class="bk-hero">
    <h1 class="bk-title">Book</h1>
  </header>

  <?php if($booking_error): ?>
    <div class="flash flash-error">
      <i data-lucide="triangle-alert"></i>
      <span><?= e($booking_error) ?></span>
    </div>
  <?php endif; ?>

  <div class="bs-steps" id="bsSteps" aria-label="Progress">
    <?php foreach(['Service','Details','Frequency','Language','Review'] as $i=>$lbl): ?>
      <div class="bs-step<?= $i===0?' is-active':'' ?>" id="sind-<?= $i+1 ?>"><?= $lbl ?></div>
    <?php endforeach; ?>
  </div>

  <form method="POST" id="wizForm" novalidate>
    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>"/>
    <input type="hidden" name="wizard_submit" value="1"/>

    <div class="bs-panel is-on" id="wp-1">
      <h2 class="bs-q">Which services do you need?</h2>
      <p class="bs-hint">Select one or more.</p>
      <div class="st-group">
        <?php foreach($services as $idx => $sv):
          $tone = $ico_tones[$idx % count($ico_tones)];
        ?>
          <label class="bs-check-row">
            <input type="checkbox" name="service_ids[]" value="<?= (int)$sv['id'] ?>" class="svc-chk"/>
            <span class="bs-check-ico<?= $tone ? ' '.$tone : '' ?>"><i data-lucide="<?= svc_lucide_icon($sv['name']) ?>"></i></span>
            <span class="bs-check-body"><strong><?= e($sv['name']) ?></strong></span>
            <span class="bs-check-mark"><i data-lucide="check"></i></span>
          </label>
        <?php endforeach; ?>
      </div>
      <div class="bs-nav">
        <button type="button" class="bs-btn-next" onclick="wNext(1)">Continue <i data-lucide="arrow-right"></i></button>
      </div>
    </div>

    <div class="bs-panel" id="wp-2">
      <h2 class="bs-q">Details</h2>
      <p class="bs-hint">Tell us more about what you need.</p>
      <div id="dynamicStep2"></div>
      <div class="bs-nav">
        <button type="button" class="bs-btn-back" onclick="wBack(2)"><i data-lucide="arrow-left"></i> Back</button>
        <button type="button" class="bs-btn-next" onclick="wNext(2)">Continue <i data-lucide="arrow-right"></i></button>
      </div>
    </div>

    <div class="bs-panel" id="wp-3">
      <h2 class="bs-q">How often?</h2>
      <p class="bs-hint">Pick a schedule that fits.</p>
      <div class="st-group">
        <?php foreach(['3 days/week','5 days/week','6 days/week','Temporary Work'] as $freq): ?>
          <label class="bs-radio-row">
            <input type="radio" name="frequency" value="<?= e($freq) ?>"/>
            <span><?= e($freq) ?></span>
            <span class="bs-radio-dot" aria-hidden="true"></span>
          </label>
        <?php endforeach; ?>
      </div>
      <div class="st-group bs-hidden" id="tempDaysWrap">
        <div class="bs-field">
          <label for="durationDays">Number of days</label>
          <input type="number" id="durationDays" name="duration" placeholder="e.g. 5" min="1"/>
        </div>
      </div>
      <div class="bs-nav">
        <button type="button" class="bs-btn-back" onclick="wBack(3)"><i data-lucide="arrow-left"></i> Back</button>
        <button type="button" class="bs-btn-next" onclick="wNext(3)">Continue <i data-lucide="arrow-right"></i></button>
      </div>
    </div>

    <div class="bs-panel" id="wp-4">
      <h2 class="bs-q">Language</h2>
      <p class="bs-hint">Languages your worker should speak.</p>
      <div class="st-group">
        <?php foreach(['English','French','Swahili','Kinyarwanda'] as $lang): ?>
          <label class="bs-check-row">
            <input type="checkbox" name="languages[]" value="<?= e($lang) ?>"/>
            <span class="bs-check-body"><strong><?= e($lang) ?></strong></span>
            <span class="bs-check-mark"><i data-lucide="check"></i></span>
          </label>
        <?php endforeach; ?>
      </div>
      <p class="bs-label" style="margin-top:14px">Stay type</p>
      <div class="st-group bs-toggle-grid">
        <label class="bs-check-row" id="liveOutItem">
          <input type="checkbox" name="live_out" value="1" id="liveOutChk" onchange="toggleLivingArea()"/>
          <span class="bs-check-body"><strong>Live Out</strong></span>
          <span class="bs-check-mark"><i data-lucide="check"></i></span>
        </label>
        <label class="bs-check-row">
          <input type="checkbox" name="live_in" value="1"/>
          <span class="bs-check-body"><strong>Live In</strong></span>
          <span class="bs-check-mark"><i data-lucide="check"></i></span>
        </label>
      </div>
      <div class="st-group bs-hidden" id="livingAreaField">
        <div class="bs-field">
          <label for="livingArea">Living area</label>
          <select id="livingArea" name="living_area">
            <option value="">Select area…</option>
            <option value="Within Kigali">Within Kigali</option>
            <option value="Outside Kigali">Outside Kigali</option>
          </select>
        </div>
      </div>
      <div class="st-group">
        <div class="bs-field">
          <label for="neighbourhood">Neighbourhood <span style="color:var(--soft);font-weight:500">(optional)</span></label>
          <input type="text" id="neighbourhood" name="neighbourhood" placeholder="e.g. Kicukiro"/>
        </div>
      </div>
      <div class="bs-nav">
        <button type="button" class="bs-btn-back" onclick="wBack(4)"><i data-lucide="arrow-left"></i> Back</button>
        <button type="button" class="bs-btn-next" onclick="wNext(4)">Continue <i data-lucide="arrow-right"></i></button>
      </div>
    </div>

    <div class="bs-panel" id="wp-5">
      <h2 class="bs-q">Review</h2>
      <p class="bs-hint">Confirm and submit your request.</p>

      <div class="bs-price">
        <div>
          <div class="bs-price-label">Estimated monthly fee</div>
          <div class="bs-price-sub">From 50,000 RWF</div>
        </div>
        <div class="bs-price-amt" id="priceBadge">0 RWF</div>
      </div>

      <div class="st-group">
        <div class="bs-sum-row"><em>Services</em><span id="s-svcs">—</span></div>
        <div class="bs-sum-row"><em>Frequency</em><span id="s-freq">—</span></div>
        <div class="bs-sum-row"><em>Languages</em><span id="s-lang">—</span></div>
        <div class="bs-sum-row"><em>Details</em><span id="s-details">—</span></div>
      </div>

      <p class="bs-profile-note"><i data-lucide="circle-check"></i> Account details are filled automatically.</p>
      <div class="st-group">
        <div class="bs-sum-row"><em>Name</em><span><?= e($p_name) ?></span></div>
        <div class="bs-sum-row"><em>Phone</em><span><?= e($p_phone ?: 'Not set') ?></span></div>
        <div class="bs-sum-row"><em>Email</em><span><?= e($p_email) ?></span></div>
      </div>

      <input type="hidden" name="name"  value="<?= e($p_name)  ?>"/>
      <input type="hidden" name="phone" value="<?= e($p_phone) ?>"/>
      <input type="hidden" name="email" value="<?= e($p_email) ?>"/>

      <p class="bs-terms">
        By submitting you agree to our
        <a href="<?= BASE_URL ?>/terms" target="_blank">Terms</a> and
        <a href="<?= BASE_URL ?>/privacy" target="_blank">Privacy Policy</a>.
      </p>

      <div class="bs-nav">
        <button type="button" class="bs-btn-back" onclick="wBack(5)"><i data-lucide="arrow-left"></i> Back</button>
        <button type="submit" class="bs-btn-next" id="submitBtn">
          <span id="btnTxt">Submit Request</span> <i data-lucide="send"></i>
        </button>
      </div>
    </div>
  </form>
</div>

<script>
var FEES         = <?= $fees_json ?>;
var SVC_MAP      = <?= $services_json ?>;
var TOTAL_STEPS  = 5;
var SVC_CLEANING     = 6;
var SVC_HOUSEKEEPING = 7;
var SVC_CHEFS        = 9;
var curStep = 1;

<?php if($booking_error): ?>
document.addEventListener('DOMContentLoaded',function(){goStep(5);});
<?php endif; ?>

function refreshIcons(){ if(window.lucide) lucide.createIcons(); }

function goStep(n){
  document.querySelectorAll('.bs-panel').forEach(function(p){p.classList.remove('is-on');});
  var p=document.getElementById('wp-'+n);if(p)p.classList.add('is-on');
  for(var i=1;i<=TOTAL_STEPS;i++){
    var el=document.getElementById('sind-'+i);if(!el)continue;
    el.classList.remove('is-active','is-done');
    if(i<n)el.classList.add('is-done');
    else if(i===n)el.classList.add('is-active');
  }
  curStep=n;
  if(n===TOTAL_STEPS) updateSummary();
  window.scrollTo({top:0,behavior:'smooth'});
}

function wNext(from){
  if(from===1){
    if(!document.querySelectorAll('.svc-chk:checked').length){alert('Please select at least one service.');return;}
    buildDynamicStep2();
  }
  if(from===2){if(!validateStep2())return;}
  if(from===3){if(!document.querySelector('[name="frequency"]:checked')){alert('Please select how often you need the service.');return;}}
  goStep(from+1);
}
function wBack(from){goStep(from-1);}

function getSelectedServices(){
  return Array.from(document.querySelectorAll('.svc-chk:checked')).map(function(c){return parseInt(c.value);});
}

function buildDynamicStep2(){
  var selected=getSelectedServices();
  var html='';
  selected.forEach(function(sid){
    if(sid===SVC_CLEANING)          html+=buildCleaningSection(SVC_MAP[sid]||'Cleaning');
    else if(sid===SVC_HOUSEKEEPING) html+=buildHousekeepingSection(SVC_MAP[sid]||'Housekeeping');
    else if(sid===SVC_CHEFS)        html+=buildChefsSection(SVC_MAP[sid]||'Chefs');
  });
  document.getElementById('dynamicStep2').innerHTML=html;
  document.querySelectorAll('[name="chef_type"]').forEach(function(r){r.addEventListener('change',toggleChefFields);});
  refreshIcons();
}

function buildOptionRows(items){
  return '<div class="st-group bs-toggle-grid">'+items.map(function(it){
    return '<label class="bs-check-row"><input type="checkbox" name="'+it.name+'" value="1"/><span class="bs-check-body"><strong>'+it.label+'</strong></span><span class="bs-check-mark"><i data-lucide="check"></i></span></label>';
  }).join('')+'</div>';
}

function buildCleaningSection(name){
  return '<div class="bs-section-card"><div class="bs-section-head"><i data-lucide="sparkles"></i> '+name+'</div>'+
    '<div class="bs-field"><label>Number of rooms</label><input type="number" name="rooms" placeholder="e.g. 3" min="1"/></div>'+
    buildOptionRows([
      {name:'outdoor_areas',label:'Outdoor Areas'},
      {name:'has_car',label:'Car Cleaning'},
      {name:'has_pool',label:'Has Pool'},
      {name:'dish_washing',label:'Dish Washing'},
      {name:'has_pets',label:'Pets'}
    ])+'</div>';
}

function buildHousekeepingSection(name){
  return '<div class="bs-section-card"><div class="bs-section-head"><i data-lucide="house"></i> '+name+'</div>'+
    '<div class="bs-field"><label>Number of rooms</label><input type="number" name="rooms" placeholder="e.g. 3" min="1"/></div>'+
    buildOptionRows([
      {name:'outdoor_areas',label:'Outdoor Areas'},
      {name:'has_car',label:'Car Cleaning'},
      {name:'has_pool',label:'Has Pool'},
      {name:'dish_washing',label:'Dish Washing'},
      {name:'has_pets',label:'Pets'},
      {name:'laundry',label:'Laundry & Ironing'}
    ])+'</div>';
}

function buildChefsSection(name){
  return '<div class="bs-section-card"><div class="bs-section-head"><i data-lucide="chef-hat"></i> '+name+'</div>'+
    '<p class="bs-label" style="padding:12px 14px 0;margin:0">Chef type</p>'+
    '<div class="st-group" style="box-shadow:none;border-radius:0;margin:0">'+
      '<label class="bs-radio-row"><input type="radio" name="chef_type" value="events"/><span>Chef for Events</span><span class="bs-radio-dot"></span></label>'+
      '<label class="bs-radio-row"><input type="radio" name="chef_type" value="home"/><span>Chef/Cook for Home</span><span class="bs-radio-dot"></span></label>'+
    '</div>'+
    '<div class="bs-chef-fields" id="chefEventsFields">'+
      '<div class="bs-field"><label>Expected number of people</label><input type="number" name="num_people" placeholder="e.g. 20" min="1"/></div>'+
      '<div class="st-group" style="box-shadow:none;border-radius:0;margin:0">'+
        '<label class="bs-radio-row"><input type="radio" name="needs_menu_choice" value="1" onchange="setMenuVal(1)"/><span>Need a Menu</span><span class="bs-radio-dot"></span></label>'+
        '<label class="bs-radio-row"><input type="radio" name="needs_menu_choice" value="0" onchange="setMenuVal(0)"/><span>No Menu Needed</span><span class="bs-radio-dot"></span></label>'+
      '</div><input type="hidden" name="needs_menu" id="needsMenuVal" value="0"/>'+
    '</div>'+
    '<div class="bs-chef-fields" id="chefHomeFields">'+
      '<div class="bs-field"><label>Number of people</label><input type="number" name="num_people" placeholder="e.g. 4" min="1"/></div>'+
      '<div class="bs-field"><label>Number of adults</label><input type="number" name="num_adults" placeholder="e.g. 2" min="1"/></div>'+
    '</div></div>';
}

function setMenuVal(v){var el=document.getElementById('needsMenuVal');if(el)el.value=v;}

function toggleChefFields(){
  var val=document.querySelector('[name="chef_type"]:checked');
  var evF=document.getElementById('chefEventsFields');
  var hmF=document.getElementById('chefHomeFields');
  if(!val||!evF||!hmF)return;
  evF.classList.toggle('is-on',val.value==='events');
  hmF.classList.toggle('is-on',val.value==='home');
}

function validateStep2(){
  var selected=getSelectedServices();
  var ok=true;
  selected.forEach(function(sid){
    if(sid===SVC_CHEFS&&!document.querySelector('[name="chef_type"]:checked')){
      alert('Please select the type of chef you need.');ok=false;
    }
  });
  return ok;
}

function toggleLivingArea(){
  var chk=document.getElementById('liveOutChk');
  var field=document.getElementById('livingAreaField');
  if(field)field.classList.toggle('bs-hidden',!chk.checked);
}

document.querySelectorAll('[name="frequency"]').forEach(function(r){
  r.addEventListener('change',function(){
    var w=document.getElementById('tempDaysWrap');
    if(w)w.classList.toggle('bs-hidden',this.value!=='Temporary Work');
  });
});

function calcPrice(){
  var selected=getSelectedServices();
  var total=0;
  selected.forEach(function(sid){
    var f=FEES[sid]||{};
    if(sid===SVC_CLEANING||sid===SVC_HOUSEKEEPING){
      total+=parseFloat(f['base']||0);
      var roomsEl=document.querySelector('[name="rooms"]');
      var rooms=roomsEl?parseInt(roomsEl.value)||1:1;
      total+=parseFloat(f['per_room']||0)*rooms;
      if(document.querySelector('[name="outdoor_areas"]:checked')) total+=parseFloat(f['outdoor']||0);
      if(document.querySelector('[name="has_car"]:checked'))       total+=parseFloat(f['car']||0);
      if(document.querySelector('[name="has_pool"]:checked'))      total+=parseFloat(f['pool']||0);
      if(document.querySelector('[name="dish_washing"]:checked'))  total+=parseFloat(f['dishes']||0);
      if(document.querySelector('[name="has_pets"]:checked'))      total+=parseFloat(f['pets']||0);
      if(sid===SVC_HOUSEKEEPING&&document.querySelector('[name="laundry"]:checked')) total+=parseFloat(f['laundry']||0);
    }
    if(sid===SVC_CHEFS){
      var ct=document.querySelector('[name="chef_type"]:checked');
      if(ct&&ct.value==='events'){
        total+=parseFloat(f['event_base']||0);
        var ppl=parseInt((document.querySelector('[name="num_people"]')||{}).value)||1;
        total+=parseFloat(f['per_person']||0)*ppl;
        var nm=document.getElementById('needsMenuVal');
        if(nm&&nm.value==='1') total+=parseFloat(f['menu']||0);
      } else if(ct&&ct.value==='home'){
        total+=parseFloat(f['home_base']||0);
        var ppl2=parseInt((document.querySelector('[name="num_people"]')||{}).value)||1;
        total+=parseFloat(f['home_per_person']||0)*ppl2;
      }
    }
  });
  return total>0?Math.max(50000,total):0;
}

function updateSummary(){
  var selected=getSelectedServices();
  var svcNames=selected.map(function(id){return SVC_MAP[id]||'#'+id;}).join(' + ');
  var freq=document.querySelector('[name="frequency"]:checked');
  var langs=Array.from(document.querySelectorAll('[name="languages[]"]:checked')).map(function(l){return l.value;}).join(', ');
  var details=[];
  var roomsEl=document.querySelector('[name="rooms"]');
  if(roomsEl&&roomsEl.value)details.push(roomsEl.value+' rooms');
  if(document.querySelector('[name="outdoor_areas"]:checked'))details.push('Outdoor areas');
  if(document.querySelector('[name="has_car"]:checked'))      details.push('Car cleaning');
  if(document.querySelector('[name="has_pool"]:checked'))     details.push('Pool');
  if(document.querySelector('[name="dish_washing"]:checked')) details.push('Dish washing');
  if(document.querySelector('[name="has_pets"]:checked'))     details.push('Pets');
  if(document.querySelector('[name="laundry"]:checked'))      details.push('Laundry & ironing');
  var ct=document.querySelector('[name="chef_type"]:checked');
  if(ct)details.push('Chef for '+ct.value);
  var pplEl=document.querySelector('[name="num_people"]');
  if(pplEl&&pplEl.value)details.push(pplEl.value+' people');
  var price=calcPrice();
  function set(id,val){var el=document.getElementById(id);if(el)el.textContent=val||'—';}
  set('s-svcs',svcNames);
  set('s-freq',freq?freq.value:'—');
  set('s-lang',langs||'No preference');
  set('s-details',details.join(', ')||'—');
  var pb=document.getElementById('priceBadge');
  if(pb)pb.textContent=price.toLocaleString()+' RWF';
}

document.getElementById('wizForm').addEventListener('submit',function(){
  var btn=document.getElementById('submitBtn');
  if(btn){btn.classList.add('is-loading');document.getElementById('btnTxt').textContent='Submitting...';}
});
</script>
<?php include __DIR__ . '/../includes/dash-end.php'; ?>
