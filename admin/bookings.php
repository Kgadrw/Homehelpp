<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

requireRole('admin');

// Prevent browser caching so new bookings always show immediately
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

$admin_name = $_SESSION['user_name'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRF();
    $action     = $_POST['action']     ?? '';
    $booking_id = (int)($_POST['booking_id'] ?? 0);
    $notes      = sanitize($_POST['notes']   ?? '');
    $agent_id   = (int)($_POST['agent_id']   ?? 0);

    if ($booking_id) {
        // ── LOAD MAILER ───────────────────────────────────────
        if (!function_exists('sendBookingEmail')) {
            require_once __DIR__ . '/../includes/mailer.php';
        }
        // ── FETCH BOOKING + CLIENT INFO FOR ALL ACTIONS ───────
        $info = $conn->query("
            SELECT b.selected_services,
                   u.name AS client_name, u.email AS client_email,
                   s.name AS service_name
            FROM bookings b
            JOIN users u    ON b.client_id  = u.id
            JOIN services s ON b.service_id = s.id
            WHERE b.id = $booking_id LIMIT 1
        ")->fetch_assoc();
        $service_label = '';
        if ($info) {
            $svc_names = [];
            if (!empty($info['selected_services'])) {
                $svc_ids = array_filter(array_map('intval', explode(',', $info['selected_services'])));
                if ($svc_ids) {
                    $sv_res = $conn->query("SELECT name FROM services WHERE id IN (".implode(',', $svc_ids).")");
                    while ($sv = $sv_res->fetch_assoc()) $svc_names[] = $sv['name'];
                }
            }
            $service_label = $svc_names ? implode(' + ', $svc_names) : ($info['service_name'] ?? '');
        }

        // ── PENDING → REVIEW (triggered automatically when Admin opens View) ──
        if ($action === 'under_review' || $action === 'view_open') {
            // Only transition if currently pending
            $cur = $conn->query("SELECT status, client_id FROM bookings WHERE id=$booking_id")->fetch_assoc();
            if ($cur && $cur['status'] === 'pending') {
                $stmt = $conn->prepare("UPDATE bookings SET status='under_review' WHERE id=?");
                $stmt->bind_param('i', $booking_id); $stmt->execute();
                logNotification($cur['client_id'], 'booking_review', 'Your booking is under review. Our team will contact you shortly.');
                if ($info && !empty($info['client_email'])) {
                    sendBookingEmail(
                        $info['client_email'],
                        'Your HomeHelp Rwanda Request is Under Review',
                        buildReviewEmailHTML(['client_name'=>$info['client_name'],'service_name'=>$service_label,'booking_id'=>$booking_id])
                    );
                }
            }
            if ($action === 'view_open') {
                // Return JSON for AJAX call from View button
                header('Content-Type: application/json');
                echo json_encode(['ok' => true]);
                exit;
            }
            flashSet('success', "Booking #$booking_id is now Under Review. Client notified by email.");

        // ── REVIEW → COMPLETED ────────────────────────────────
        } elseif ($action === 'complete') {
            $stmt = $conn->prepare("UPDATE bookings SET status='completed', agent_notes=? WHERE id=?");
            $stmt->bind_param('si', $notes, $booking_id); $stmt->execute();
            $b = $conn->query("SELECT client_id FROM bookings WHERE id=$booking_id")->fetch_assoc();
            if ($b) logNotification($b['client_id'], 'booking_completed', 'Great news! A HomeHelp worker has been assigned to your request. We will be in contact shortly.');
            if ($info && !empty($info['client_email'])) {
                sendBookingEmail(
                    $info['client_email'],
                    '✅ Great News! A HomeHelp Worker Has Been Assigned — Home Help Rwanda',
                    buildCompletedEmailHTML(['client_name'=>$info['client_name'],'service_name'=>$service_label,'booking_id'=>$booking_id,'agent_note'=>$notes])
                );
            }
            flashSet('success', "Booking #$booking_id marked as Completed. Client notified by email.");

        // ── REVIEW → HOLD ─────────────────────────────────────
        } elseif ($action === 'hold') {
            $stmt = $conn->prepare("UPDATE bookings SET status='hold', agent_notes=? WHERE id=?");
            $stmt->bind_param('si', $notes, $booking_id); $stmt->execute();
            $b = $conn->query("SELECT client_id FROM bookings WHERE id=$booking_id")->fetch_assoc();
            if ($b) logNotification($b['client_id'], 'booking_hold', 'Unfortunately your request could not proceed at this time. Please contact us for more information.');
            if ($info && !empty($info['client_email'])) {
                sendBookingEmail(
                    $info['client_email'],
                    'Regarding Your HomeHelp Rwanda Request — Important Update',
                    buildHoldEmailHTML(['client_name'=>$info['client_name'],'service_name'=>$service_label,'booking_id'=>$booking_id,'agent_note'=>$notes])
                );
            }
            flashSet('success', "Booking #$booking_id placed on Hold. Client notified by email.");

        // ── APPROVE (kept for compatibility) ──────────────────
        } elseif ($action === 'approve') {
            $stmt = $conn->prepare("UPDATE bookings SET status='approved', agent_notes=? WHERE id=?");
            $stmt->bind_param('si', $notes, $booking_id); $stmt->execute();
            $b = $conn->query("SELECT client_id FROM bookings WHERE id=$booking_id")->fetch_assoc();
            if ($b) logNotification($b['client_id'], 'booking_approved', 'Your booking has been approved!');
            if ($info && !empty($info['client_email'])) {
                sendBookingEmail(
                    $info['client_email'],
                    '✅ Your Booking Has Been Approved — Home Help Rwanda',
                    buildApprovalEmailHTML(['client_name'=>$info['client_name'],'service_name'=>$service_label,'booking_id'=>$booking_id,'agent_note'=>$notes])
                );
            }
            flashSet('success', "Booking #$booking_id approved. Client notified by email.");

        } elseif ($action === 'reject') {
            $stmt = $conn->prepare("UPDATE bookings SET status='rejected', agent_notes=? WHERE id=?");
            $stmt->bind_param('si', $notes, $booking_id); $stmt->execute();
            $b = $conn->query("SELECT client_id FROM bookings WHERE id=$booking_id")->fetch_assoc();
            if ($b) logNotification($b['client_id'], 'booking_rejected', 'Your booking was not approved. Please contact us for more information.');
            flashSet('success', "Booking #$booking_id rejected.");

        } elseif ($action === 'assign_agent' && $agent_id) {
            $stmt = $conn->prepare("UPDATE bookings SET agent_id=? WHERE id=?");
            $stmt->bind_param('ii', $agent_id, $booking_id); $stmt->execute();
            flashSet('success', "Team member assigned to Booking #$booking_id.");
        }
    }
    $back_id = (int)($_POST['booking_id'] ?? 0);
    redirect(BASE_URL . '/admin/bookings' . ($back_id ? ('?id=' . $back_id) : ''));
}

$filter  = $_GET['status'] ?? 'all';
$search  = sanitize($_GET['search'] ?? '');
$view_id = (int)($_GET['id'] ?? 0);
$allowed = ['all','pending','under_review','completed','hold','approved','rejected','cancelled'];
if (!in_array($filter, $allowed)) $filter = 'all';

$cnt_stmt = $conn->query("SELECT status, COUNT(*) as cnt FROM bookings GROUP BY status");
$counts = ['all' => 0];
foreach ($cnt_stmt->fetch_all(MYSQLI_ASSOC) as $r) {
    $counts[$r['status']] = (int)$r['cnt']; $counts['all'] += (int)$r['cnt'];
}

// [label, css class, lucide icon]
$status_config = [
    'pending'      => ['Pending',      's-pending',      'clock'],
    'under_review' => ['Under Review', 's-under_review', 'search'],
    'completed'    => ['Completed',    's-completed',    'award'],
    'hold'         => ['On Hold',      's-hold',         'pause-circle'],
    'approved'     => ['Approved',     's-approved',     'check-circle-2'],
    'rejected'     => ['Rejected',     's-rejected',     'x-circle'],
    'cancelled'    => ['Cancelled',    's-cancelled',    'ban'],
];

$agents_list = $conn->query("SELECT u.id, u.name FROM users u WHERE u.role='agent' AND u.status='active' ORDER BY u.name")->fetch_all(MYSQLI_ASSOC);

$view_booking = null;
if ($view_id > 0) {
    $vs = $conn->prepare("
        SELECT b.*, s.name AS service_name, s.icon AS service_icon,
               u.name AS client_name, u.phone AS client_phone, u.email AS client_email,
               a.name AS agent_name
        FROM bookings b
        JOIN services s ON b.service_id = s.id
        JOIN users u    ON b.client_id  = u.id
        LEFT JOIN users a ON b.agent_id = a.id
        WHERE b.id = ?
        LIMIT 1
    ");
    $vs->bind_param('i', $view_id);
    $vs->execute();
    $view_booking = $vs->get_result()->fetch_assoc() ?: null;

    // Opening a pending booking moves it to under review
    if ($view_booking && $view_booking['status'] === 'pending') {
        if (!function_exists('sendBookingEmail')) {
            require_once __DIR__ . '/../includes/mailer.php';
        }
        $stmt = $conn->prepare("UPDATE bookings SET status='under_review' WHERE id=? AND status='pending'");
        $stmt->bind_param('i', $view_id);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            logNotification((int)$view_booking['client_id'], 'booking_review', 'Your booking is under review. Our team will contact you shortly.');
            $svc_names = [];
            if (!empty($view_booking['selected_services'])) {
                $svc_ids = array_filter(array_map('intval', explode(',', $view_booking['selected_services'])));
                if ($svc_ids) {
                    $sv_res = $conn->query("SELECT name FROM services WHERE id IN (" . implode(',', $svc_ids) . ")");
                    while ($sv = $sv_res->fetch_assoc()) $svc_names[] = $sv['name'];
                }
            }
            $service_label = $svc_names ? implode(' + ', $svc_names) : ($view_booking['service_name'] ?? '');
            if (!empty($view_booking['client_email'])) {
                sendBookingEmail(
                    $view_booking['client_email'],
                    'Your HomeHelp Rwanda Request is Under Review',
                    buildReviewEmailHTML([
                        'client_name' => $view_booking['client_name'],
                        'service_name' => $service_label,
                        'booking_id' => $view_id,
                    ])
                );
            }
            $view_booking['status'] = 'under_review';
            flashSet('success', "Booking #$view_id is now Under Review. Client notified by email.");
        }
    }
}

$bookings = [];
if (!$view_booking) {
    $where = "WHERE 1=1"; $params = []; $types = '';
    if ($filter !== 'all') { $where .= " AND b.status = ?"; $params[] = $filter; $types .= 's'; }
    if ($search) {
        $like = "%$search%";
        $where .= " AND (u.name LIKE ? OR s.name LIKE ? OR b.location LIKE ? OR b.neighbourhood LIKE ?)";
        $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like; $types .= 'ssss';
    }
    $stmt = $conn->prepare("
        SELECT b.*, s.name AS service_name, s.icon AS service_icon,
               u.name AS client_name, u.phone AS client_phone, u.email AS client_email,
               a.name AS agent_name
        FROM bookings b
        JOIN services s ON b.service_id = s.id
        JOIN users u    ON b.client_id  = u.id
        LEFT JOIN users a ON b.agent_id = a.id
        $where ORDER BY b.created_at DESC
    ");
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

$flash = flashGet();
$notif_count = unreadNotifCount();
$list_qs = [];
if ($filter !== 'all') $list_qs['status'] = $filter;
if ($search !== '') $list_qs['search'] = $search;
$list_href = BASE_URL . '/admin/bookings' . ($list_qs ? ('?' . http_build_query($list_qs)) : '');

// ── SHELL ─────────────────────────────────────────────────────
$page_title   = 'Bookings';
$page_heading = 'Bookings';
$dash_role    = 'admin';
$dash_page    = 'bookings';
$user_name    = $admin_name;
include __DIR__ . '/../includes/dash-head.php';
?>
</head>
<body>

<!-- ACTION MODAL -->
<div class="modal-overlay" id="actionModal">
  <div class="modal">
    <h3 id="modalTitle">Confirm Action</h3>
    <p id="modalDesc">Add a note for the client (optional).</p>
    <textarea id="modalNotes" placeholder="Optional note to client..."></textarea>
    <div class="modal-actions">
      <button class="btn btn-outline" onclick="closeActionModal()">Cancel</button>
      <button id="modalConfirmBtn" class="btn btn-navy" onclick="submitAction()">Confirm</button>
    </div>
  </div>
</div>

<!-- Hidden forms -->
<form method="POST" id="actionForm" style="display:none">
  <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>"/>
  <input type="hidden" name="action"     id="formAction"    value=""/>
  <input type="hidden" name="booking_id" id="formBookingId" value=""/>
  <input type="hidden" name="notes"      id="formNotes"     value=""/>
</form>

<?php
$assign_ids = $view_booking ? [$view_booking] : $bookings;
foreach ($assign_ids as $b): ?>
<form method="POST" id="assignForm<?= (int)$b['id'] ?>" style="display:none">
  <input type="hidden" name="csrf_token"  value="<?= generateCSRFToken() ?>"/>
  <input type="hidden" name="action"      value="assign_agent"/>
  <input type="hidden" name="booking_id"  value="<?= (int)$b['id'] ?>"/>
  <input type="hidden" name="agent_id"    id="agentVal<?= (int)$b['id'] ?>" value=""/>
</form>
<?php endforeach; ?>

<?php include __DIR__ . '/../includes/dash-sidebar.php'; ?>

<?php if ($flash): ?>
  <div class="flash flash-<?= e($flash['type']) ?>">
    <i data-lucide="<?= $flash['type']==='success' ? 'check-circle-2' : 'alert-triangle' ?>"></i>
    <span><?= e($flash['message']) ?></span>
  </div>
<?php endif; ?>

<?php if ($view_booking):
  $b = $view_booking;
  $sc = $status_config[$b['status']] ?? ['Unknown', 's-pending', 'clock'];
  $svc_names = [];
  if (!empty($b['selected_services'])) {
      $svc_ids = array_filter(array_map('intval', explode(',', $b['selected_services'])));
      if ($svc_ids) {
          $svc_result = $conn->query("SELECT name FROM services WHERE id IN (" . implode(',', $svc_ids) . ")");
          while ($sv = $svc_result->fetch_assoc()) $svc_names[] = $sv['name'];
      }
  }
  if (!$svc_names) $svc_names[] = $b['service_name'];
  $checklist = [];
  if (!empty($b['outdoor_areas'])) $checklist[] = 'Outdoor areas';
  if (!empty($b['has_car']))       $checklist[] = 'Car cleaning';
  if (!empty($b['has_pool']))      $checklist[] = 'Has pool';
  if (!empty($b['dish_washing']))  $checklist[] = 'Dish washing';
  if (!empty($b['has_pets']))      $checklist[] = 'Pets';
  if (!empty($b['laundry']))       $checklist[] = 'Laundry & ironing';
  $accomm = '—';
  if (!empty($b['live_in']))  $accomm = 'Live In';
  if (!empty($b['live_out'])) $accomm = 'Live Out' . (!empty($b['living_area']) ? ' — ' . $b['living_area'] : '');
  $svc_ids_check = array_map('intval', explode(',', $b['selected_services'] ?: '0'));
  $has_cleaning  = (in_array(6, $svc_ids_check) || in_array(7, $svc_ids_check));
  $has_chef      = in_array(9, $svc_ids_check);
  $initials = strtoupper(substr(trim($b['client_name']), 0, 1));
  $name_parts = preg_split('/\s+/', trim($b['client_name']));
  if (count($name_parts) > 1) {
      $initials = strtoupper(substr($name_parts[0], 0, 1) . substr(end($name_parts), 0, 1));
  }
  $langs = array_filter(array_map('trim', explode(',', (string)($b['languages'] ?? ''))));
  $svc_icon = serviceLucideIcon($b['service_icon'] ?? '', $b['service_name'] ?? '');
?>
<div class="bk-page bk-view-page">
  <a class="bk-back" href="<?= e($list_href) ?>"><i data-lucide="chevron-left"></i> Bookings</a>

  <header class="bk-view-hero">
    <div class="bk-view-av"><?= e($initials) ?></div>
    <h1><?= e($b['client_name']) ?></h1>
    <p class="bk-status-row <?= e($sc[1]) ?>"><?= e($sc[0]) ?></p>
    <?php if (!empty($b['client_phone']) || !empty($b['client_email'])): ?>
      <p class="bk-view-contact">
        <?php if (!empty($b['client_phone'])): ?>
          <a href="tel:<?= e(preg_replace('/\s+/', '', $b['client_phone'])) ?>"><?= e($b['client_phone']) ?></a>
        <?php endif; ?>
        <?php if (!empty($b['client_email'])): ?>
          <?php if (!empty($b['client_phone'])): ?><span class="bk-dot">·</span><?php endif; ?>
          <a href="mailto:<?= e($b['client_email']) ?>"><?= e($b['client_email']) ?></a>
        <?php endif; ?>
      </p>
    <?php endif; ?>
  </header>

  <div class="bk-view-toolbar">
    <?php if (!empty($b['client_phone'])): ?>
      <a class="bk-tool" href="tel:<?= e(preg_replace('/\s+/', '', $b['client_phone'])) ?>">
        <span class="bk-tool-ico"><i data-lucide="phone"></i></span>
        <span>Call</span>
      </a>
    <?php endif; ?>
    <?php if (!empty($b['client_email'])): ?>
      <a class="bk-tool" href="mailto:<?= e($b['client_email']) ?>">
        <span class="bk-tool-ico"><i data-lucide="mail"></i></span>
        <span>Mail</span>
      </a>
    <?php endif; ?>
    <?php if ($b['status'] === 'under_review'): ?>
      <button type="button" class="bk-tool ok" onclick="openActionModal('complete',<?= (int)$b['id'] ?>,'Complete Booking #<?= (int)$b['id'] ?>','Add a note for the client (optional).')">
        <span class="bk-tool-ico"><i data-lucide="check"></i></span>
        <span>Complete</span>
      </button>
      <button type="button" class="bk-tool hold" onclick="openActionModal('hold',<?= (int)$b['id'] ?>,'Put Booking #<?= (int)$b['id'] ?> on Hold','Please explain why this request is being closed.')">
        <span class="bk-tool-ico"><i data-lucide="pause"></i></span>
        <span>Hold</span>
      </button>
    <?php endif; ?>
  </div>

  <p class="bk-group-label">Request</p>
  <div class="bk-group">
    <div class="bk-group-row svc">
      <span class="bk-svc-icon"><i data-lucide="<?= e($svc_icon) ?>"></i></span>
      <div>
        <strong><?= e(implode(' + ', $svc_names)) ?></strong>
        <span>Booking #<?= (int)$b['id'] ?> · <?= e(date('d M Y', strtotime($b['created_at']))) ?></span>
      </div>
    </div>
  </div>

  <p class="bk-group-label">Details</p>
  <div class="bk-group bk-rows">
    <div class="bk-group-row"><span>Frequency</span><strong><?= e($b['frequency'] ?: '—') ?></strong></div>
    <div class="bk-group-row"><span>Duration</span><strong><?= e($b['duration'] ?: '—') ?></strong></div>
    <div class="bk-group-row"><span>Neighbourhood</span><strong><?= e($b['neighbourhood'] ?: '—') ?></strong></div>
    <div class="bk-group-row"><span>District</span><strong><?= e($b['district'] ?: '—') ?></strong></div>
    <div class="bk-group-row"><span>Accommodation</span><strong><?= e($accomm) ?></strong></div>
    <div class="bk-group-row"><span>Budget</span><strong><?= e($b['budget'] ?: '—') ?></strong></div>
    <div class="bk-group-row"><span>Team</span><strong><?= e($b['agent_name'] ?: 'Unassigned') ?></strong></div>
  </div>

  <?php if (!$b['agent_name'] && !empty($agents_list)): ?>
    <p class="bk-group-label">Assign</p>
    <div class="bk-group">
      <div class="bk-group-pad">
        <select class="bk-assign-lg" id="agentSel<?= (int)$b['id'] ?>" onchange="if(this.value)assignAgent(<?= (int)$b['id'] ?>)">
          <option value="">Choose team member</option>
          <?php foreach ($agents_list as $ag): ?>
            <option value="<?= (int)$ag['id'] ?>"><?= e($ag['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($has_cleaning): ?>
    <p class="bk-group-label">Property</p>
    <div class="bk-group bk-rows">
      <div class="bk-group-row"><span>Rooms</span><strong><?= e($b['rooms'] ?: '—') ?></strong></div>
      <?php foreach ($checklist as $item): ?>
        <div class="bk-group-row check"><span><i data-lucide="check"></i> <?= e($item) ?></span></div>
      <?php endforeach; ?>
      <?php if (!$checklist): ?>
        <div class="bk-group-row"><span>No extras selected</span></div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($has_chef && !empty($b['chef_type'])): ?>
    <p class="bk-group-label">Chef</p>
    <div class="bk-group bk-rows">
      <div class="bk-group-row"><span>Type</span><strong><?= e($b['chef_type'] === 'events' ? 'Chef for Events' : 'Chef/Cook for Home') ?></strong></div>
      <div class="bk-group-row"><span>People</span><strong><?= e($b['num_people'] ?: '—') ?></strong></div>
      <div class="bk-group-row"><span>Adults</span><strong><?= e($b['num_adults'] ?: '—') ?></strong></div>
      <div class="bk-group-row"><span>Menu</span><strong><?= !empty($b['needs_menu']) ? 'Yes' : 'No' ?></strong></div>
    </div>
  <?php endif; ?>

  <p class="bk-group-label">Languages</p>
  <div class="bk-group">
    <div class="bk-group-pad bk-tags">
      <?php if ($langs): foreach ($langs as $l): ?>
        <span class="detail-tag"><?= e($l) ?></span>
      <?php endforeach; else: ?>
        <span class="bk-muted">No preference</span>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!empty($b['requirements'])): ?>
    <p class="bk-group-label">Requirements</p>
    <div class="bk-group"><div class="bk-group-pad"><?= e($b['requirements']) ?></div></div>
  <?php endif; ?>

  <?php if (!empty($b['agent_notes'])): ?>
    <p class="bk-group-label">Team note</p>
    <div class="bk-group"><div class="bk-group-pad bk-note"><?= e($b['agent_notes']) ?></div></div>
  <?php endif; ?>
</div>

<?php else: ?>
<div class="bk-page">
  <header class="bk-hero">
    <h1 class="bk-title">Bookings</h1>
  </header>

  <div class="filter-bar bk-filters">
    <div class="filter-tabs">
      <?php
      $tabs = ['all'=>'All','pending'=>'Pending','under_review'=>'Under Review','completed'=>'Completed','hold'=>'On Hold','approved'=>'Approved','rejected'=>'Rejected'];
      foreach ($tabs as $k => $lbl):
        $cnt = $counts[$k] ?? 0;
        if ($k !== 'all' && $cnt === 0) continue;
      ?>
        <a href="?status=<?= $k ?><?= $search ? '&search='.urlencode($search) : '' ?>"
           class="filter-tab <?= $filter===$k ? 'active':'' ?>">
          <?= $lbl ?> <span class="filter-count"><?= $cnt ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <form method="GET" class="search-wrap">
      <i data-lucide="search"></i>
      <?php if ($filter !== 'all'): ?><input type="hidden" name="status" value="<?= e($filter) ?>"/><?php endif; ?>
      <input type="text" name="search" placeholder="Search" value="<?= e($search) ?>" autocomplete="off"/>
    </form>
  </div>

  <section class="bk-list" aria-label="Bookings table">
    <header class="bk-list-head">
      <h2>Requests</h2>
      <span><?= count($bookings) ?> shown<?= $filter !== 'all' ? ' · ' . e(str_replace('_', ' ', $filter)) : '' ?></span>
    </header>

    <?php if (empty($bookings)): ?>
      <div class="bk-empty">
        <i data-lucide="calendar-x"></i>
        <h4>No bookings</h4>
        <p>Nothing matches<?= $search ? ' “' . e($search) . '”' : ' this filter' ?>.</p>
      </div>
    <?php else: ?>
      <div class="bk-table-wrap">
        <table class="bk-table">
          <thead>
            <tr>
              <th class="bk-col-client">Client</th>
              <th class="bk-col-service">Service</th>
              <th class="bk-col-place">Location</th>
              <th class="bk-col-date">Date</th>
              <th class="bk-col-status">Status</th>
              <th class="bk-col-actions"></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($bookings as $b):
              $sc = $status_config[$b['status']] ?? ['Unknown', 's-pending', 'clock'];
              $svc_names = [];
              if (!empty($b['selected_services'])) {
                  $svc_ids = array_filter(array_map('intval', explode(',', $b['selected_services'])));
                  if ($svc_ids) {
                      $svc_result = $conn->query("SELECT name FROM services WHERE id IN (" . implode(',', $svc_ids) . ")");
                      while ($sv = $svc_result->fetch_assoc()) $svc_names[] = $sv['name'];
                  }
              }
              if (!$svc_names) $svc_names[] = $b['service_name'];
              $created_ts = strtotime($b['created_at']);
              $day_key = date('Y-m-d', $created_ts);
              if ($day_key === date('Y-m-d')) $date_label = date('H:i', $created_ts);
              elseif ($day_key === date('Y-m-d', strtotime('-1 day'))) $date_label = 'Yesterday';
              elseif (date('Y', $created_ts) === date('Y')) $date_label = date('j M', $created_ts);
              else $date_label = date('j M Y', $created_ts);
              $place = $b['neighbourhood'] ?: ($b['location'] ?: '—');
              $svc_line = implode(' + ', $svc_names);
              $initials = strtoupper(substr(trim($b['client_name']), 0, 1));
              $name_parts = preg_split('/\s+/', trim($b['client_name']));
              if (count($name_parts) > 1) {
                  $initials = strtoupper(substr($name_parts[0], 0, 1) . substr(end($name_parts), 0, 1));
              }
              $view_href = BASE_URL . '/admin/bookings?id=' . (int)$b['id'];
            ?>
              <tr class="bk-tr<?= $b['status'] === 'pending' ? ' is-unread' : '' ?>">
                <td class="bk-col-client">
                  <a class="bk-cell-link bk-client" href="<?= e($view_href) ?>">
                    <span class="bk-av"><?= e($initials) ?></span>
                    <span class="bk-client-text">
                      <strong><?= e($b['client_name']) ?></strong>
                      <?php if (!empty($b['client_phone'])): ?><span><?= e($b['client_phone']) ?></span><?php endif; ?>
                    </span>
                  </a>
                </td>
                <td class="bk-col-service"><span class="bk-svc"><?= e($svc_line) ?></span></td>
                <td class="bk-col-place"><span class="bk-place"><?= e($place) ?></span></td>
                <td class="bk-col-date"><time datetime="<?= e(date('c', $created_ts)) ?>"><?= e($date_label) ?></time></td>
                <td class="bk-col-status">
                  <span class="bk-status-chip <?= e($sc[1]) ?>"><?= e($sc[0]) ?></span>
                </td>
                <td class="bk-col-actions">
                  <div class="bk-actions">
                    <a class="bk-icon-btn view" href="<?= e($view_href) ?>" title="View"><i data-lucide="eye"></i></a>
                    <?php if ($b['status'] === 'under_review'): ?>
                      <button type="button" class="bk-icon-btn ok" title="Complete"
                        onclick="openActionModal('complete',<?= (int)$b['id'] ?>,'Complete Booking #<?= (int)$b['id'] ?>','Add a note for the client (optional).')">
                        <i data-lucide="check"></i>
                      </button>
                      <button type="button" class="bk-icon-btn hold" title="Hold"
                        onclick="openActionModal('hold',<?= (int)$b['id'] ?>,'Put Booking #<?= (int)$b['id'] ?> on Hold','Please explain why this request is being closed.')">
                        <i data-lucide="pause"></i>
                      </button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
<?php endif; ?>

<script>
function refreshIcons(){ if (window.lucide) lucide.createIcons(); }
function icon(name){ return '<i data-lucide="' + name + '"></i>'; }

var _ca='',_ci=0;
function openActionModal(action,id,title,desc){
  _ca=action;_ci=id;
  document.getElementById('modalTitle').textContent=title;
  document.getElementById('modalDesc').textContent=desc;
  document.getElementById('modalNotes').value='';
  var btn=document.getElementById('modalConfirmBtn');
  if(action==='complete'){
    btn.className='btn btn-navy';
    btn.innerHTML=icon('award')+' Complete';
  } else if(action==='hold'){
    btn.className='btn btn-danger';
    btn.innerHTML=icon('pause-circle')+' Confirm Hold';
  } else {
    btn.className='btn btn-navy';
    btn.textContent='Confirm';
  }
  refreshIcons();
  document.getElementById('actionModal').classList.add('open');
  document.body.style.overflow='hidden';
}
function closeActionModal(){
  document.getElementById('actionModal').classList.remove('open');
  document.body.style.overflow='';
}
function submitAction(){
  document.getElementById('formAction').value=_ca;
  document.getElementById('formBookingId').value=_ci;
  document.getElementById('formNotes').value=document.getElementById('modalNotes').value;
  document.getElementById('actionForm').submit();
}
function assignAgent(id){
  var sel=document.getElementById('agentSel'+id);
  if(!sel || !sel.value){alert('Please select a team member first.');return;}
  document.getElementById('agentVal'+id).value=sel.value;
  document.getElementById('assignForm'+id).submit();
}
document.getElementById('actionModal').addEventListener('click',function(e){
  if(e.target===this) closeActionModal();
});
</script>
<?php include __DIR__ . '/../includes/dash-end.php'; ?>
