<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

requireRole('client');

$user_id   = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];

// ── CANCEL BOOKING ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_booking'])) {
    verifyCSRF();
    $booking_id = (int)($_POST['booking_id'] ?? 0);
    $stmt = $conn->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ? AND client_id = ? AND status = 'pending'");
    $stmt->bind_param('ii', $booking_id, $user_id);
    $stmt->execute();
    if ($stmt->affected_rows > 0) {
        flashSet('success', 'Booking cancelled successfully.');
    } else {
        flashSet('error', 'This booking cannot be cancelled. Only pending bookings can be cancelled.');
    }
    redirect(BASE_URL . '/my-bookings');
}

// ── FILTER ────────────────────────────────────────────────────
$filter = $_GET['status'] ?? 'all';
$allowed_filters = ['all','pending','under_review','completed','hold','approved','rejected','cancelled'];
if (!in_array($filter, $allowed_filters)) $filter = 'all';

// ── FETCH BOOKINGS (all wizard columns) ───────────────────────
$where  = "WHERE b.client_id = ?";
$params = [$user_id];
$types  = 'i';
if ($filter !== 'all') { $where .= " AND b.status = ?"; $params[] = $filter; $types .= 's'; }

$stmt = $conn->prepare("
    SELECT b.*,
           s.name AS service_name,
           s.icon AS service_icon,
           u.name AS team_name
    FROM bookings b
    JOIN services s ON b.service_id = s.id
    LEFT JOIN users u ON b.agent_id = u.id
    $where
    ORDER BY b.created_at DESC
");
$stmt->bind_param($types, ...$params);
$stmt->execute();
$bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ── COUNT PER STATUS ──────────────────────────────────────────
$count_stmt = $conn->prepare("SELECT status, COUNT(*) as cnt FROM bookings WHERE client_id = ? GROUP BY status");
$count_stmt->bind_param('i', $user_id);
$count_stmt->execute();
$counts_raw = $count_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$counts = ['all' => 0];
foreach ($counts_raw as $row) {
    $counts[$row['status']] = (int)$row['cnt'];
    $counts['all'] += (int)$row['cnt'];
}

$flash = flashGet();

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

$page_title = 'My Bookings';
include __DIR__ . '/../includes/dash-head.php';
?>
<style>
/* Modal-only styles (list UI uses shared bk-* from dash.css) */
.modal-icon{width:44px;height:44px;border-radius:12px;background:var(--danger-bg);color:var(--danger);display:flex;align-items:center;justify-content:center;margin-bottom:14px}
.modal-icon i,.modal-icon svg.lucide{width:20px;height:20px}
.btn-modal-cancel{padding:10px 18px;border-radius:999px;border:0;background:rgba(118,118,128,.12);color:var(--accent);font-size:.88rem;font-weight:600;cursor:pointer;font-family:var(--font)}
.btn-modal-cancel:hover{background:rgba(118,118,128,.18)}
.btn-modal-confirm{padding:10px 18px;border-radius:999px;background:var(--danger);border:none;color:#fff;font-size:.88rem;font-weight:700;cursor:pointer;font-family:var(--font)}

.detail-box{background:var(--surface);border:0;border-radius:18px;max-width:640px;width:100%;box-shadow:0 24px 80px rgba(0,0,0,.22);overflow:hidden;max-height:90vh;display:flex;flex-direction:column;color:var(--text)}
.detail-head{background:var(--surface);padding:18px 20px 12px;display:flex;align-items:center;justify-content:space-between;flex-shrink:0;border-bottom:.5px solid var(--line)}
.detail-head-left{display:flex;align-items:center;gap:14px;min-width:0}
.detail-svc-icon{width:42px;height:42px;border-radius:11px;background:linear-gradient(180deg,#5ac8fa,#007aff);color:#fff;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.detail-svc-icon i,.detail-svc-icon svg.lucide{width:20px;height:20px;stroke:#fff;color:#fff}
.detail-svc-name{font-size:1.02rem;font-weight:800;color:var(--text);letter-spacing:-.02em}
.detail-ref{font-size:.75rem;color:var(--muted);margin-top:2px}
.detail-close{width:34px;height:34px;border-radius:50%;background:rgba(118,118,128,.12);border:none;color:var(--muted);cursor:pointer;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.detail-close:hover{background:rgba(118,118,128,.2);color:var(--text)}
.detail-close i,.detail-close svg.lucide{width:16px;height:16px}
.detail-status-bar{padding:10px 20px;background:var(--bg);border-bottom:.5px solid var(--line);display:flex;align-items:center;justify-content:space-between;flex-shrink:0}
.detail-status-label{font-size:.78rem;font-weight:600;color:var(--muted)}
.detail-body{padding:18px 20px;overflow-y:auto;flex:1;background:var(--bg)}
.detail-section{margin-bottom:18px}
.detail-section:last-child{margin-bottom:0}
.detail-section-title{font-size:.68rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);margin-bottom:10px;padding-bottom:6px;border-bottom:.5px solid var(--line);display:flex;align-items:center;gap:6px}
.detail-section-title i,.detail-section-title svg.lucide{width:14px;height:14px}
.detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.detail-field{display:flex;flex-direction:column;gap:3px}
.detail-field-label{display:flex;align-items:center;gap:5px;font-size:.7rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.05em}
.detail-field-label i,.detail-field-label svg.lucide{width:12px;height:12px}
.detail-field-value{font-size:.87rem;font-weight:600;color:var(--text)}
.detail-tags{display:flex;flex-wrap:wrap;gap:6px;margin-top:2px}
.detail-checklist{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px}
.detail-team-note{background:var(--surface);border-radius:12px;padding:12px 14px;font-size:.85rem;color:var(--text);box-shadow:inset 0 0 0 .5px var(--line)}
.detail-empty{font-size:.84rem;color:var(--soft);font-style:italic}
.detail-foot{padding:12px 20px;border-top:.5px solid var(--line);display:flex;justify-content:flex-end;flex-shrink:0;background:var(--surface)}
.btn-detail-close{padding:9px 20px;border-radius:999px;background:var(--accent);color:#fff;font-family:var(--font);font-size:.87rem;font-weight:700;border:none;cursor:pointer}
.btn-detail-close:hover{opacity:.92}
@media(max-width:768px){.detail-grid,.detail-checklist{grid-template-columns:1fr}}
</style>
<?php
echo '</head><body>';
$dash_role     = 'client';
$dash_page     = 'bookings';
$page_heading  = 'My Bookings';
$user_name     = $_SESSION['user_name'];
$badge_pending = (int)($counts['pending'] ?? 0);
$topbar_action_href  = BASE_URL . '/book';
$topbar_action_label = 'New Booking';
$topbar_action_icon  = 'plus';
include __DIR__ . '/../includes/dash-sidebar.php';
?>

      <!-- CANCEL MODAL -->
      <div class="modal-overlay" id="cancelModal">
        <div class="modal">
          <div class="modal-icon"><i data-lucide="triangle-alert"></i></div>
          <h3>Cancel Booking?</h3>
          <p>Are you sure you want to cancel this booking? This action cannot be undone.</p>
          <div class="modal-actions">
            <button type="button" class="btn-modal-cancel" onclick="closeCancelModal()">Keep Booking</button>
            <button type="button" class="btn-modal-confirm" onclick="confirmCancel()">Yes, Cancel It</button>
          </div>
        </div>
      </div>
      <form method="POST" id="cancelForm" style="display:none">
        <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>"/>
        <input type="hidden" name="cancel_booking" value="1"/>
        <input type="hidden" name="booking_id" id="cancelBookingId" value=""/>
      </form>

      <!-- VIEW DETAILS MODAL -->
      <div class="detail-overlay" id="detailModal" onclick="handleOverlay(event)">
        <div class="detail-box">

          <div class="detail-head">
            <div class="detail-head-left">
              <div class="detail-svc-icon" id="dm_icon"><i data-lucide="briefcase"></i></div>
              <div>
                <div class="detail-svc-name" id="dm_service">Service</div>
                <div class="detail-ref" id="dm_ref">Booking #</div>
              </div>
            </div>
            <button type="button" class="detail-close" onclick="closeDetailModal()" aria-label="Close"><i data-lucide="x"></i></button>
          </div>

          <div class="detail-status-bar">
            <span class="detail-status-label">Current Status</span>
            <span class="bk-status-chip" id="dm_status_pill">Pending</span>
          </div>

          <div class="detail-body">

            <div class="detail-section">
              <div class="detail-section-title"><i data-lucide="sparkles"></i> Services Requested</div>
              <div id="dm_services_tags" class="detail-tags"></div>
            </div>

            <div class="detail-section">
              <div class="detail-section-title"><i data-lucide="clipboard-list"></i> Booking Details</div>
              <div class="detail-grid">
                <div class="detail-field"><span class="detail-field-label"><i data-lucide="repeat"></i> Frequency</span><span class="detail-field-value" id="dm_frequency">—</span></div>
                <div class="detail-field"><span class="detail-field-label"><i data-lucide="timer"></i> Duration</span><span class="detail-field-value" id="dm_duration">—</span></div>
                <div class="detail-field"><span class="detail-field-label"><i data-lucide="map-pin"></i> Neighbourhood</span><span class="detail-field-value" id="dm_neighbourhood">—</span></div>
                <div class="detail-field"><span class="detail-field-label"><i data-lucide="calendar"></i> Submitted</span><span class="detail-field-value" id="dm_submitted">—</span></div>
                <div class="detail-field"><span class="detail-field-label"><i data-lucide="house"></i> Accommodation</span><span class="detail-field-value" id="dm_accomm">—</span></div>
                <div class="detail-field"><span class="detail-field-label"><i data-lucide="user"></i> Assigned Team</span><span class="detail-field-value" id="dm_team">—</span></div>
              </div>
            </div>

            <div class="detail-section" id="dm_cleaning_section">
              <div class="detail-section-title"><i data-lucide="door-open"></i> Property Details</div>
              <div class="detail-field">
                <span class="detail-field-label">Rooms</span>
                <span class="detail-field-value" id="dm_rooms">—</span>
              </div>
              <div class="detail-checklist" id="dm_checklist"></div>
            </div>

            <div class="detail-section" id="dm_chef_section">
              <div class="detail-section-title"><i data-lucide="chef-hat"></i> Chef Details</div>
              <div class="detail-grid">
                <div class="detail-field"><span class="detail-field-label">Chef Type</span><span class="detail-field-value" id="dm_chef_type">—</span></div>
                <div class="detail-field"><span class="detail-field-label">Number of People</span><span class="detail-field-value" id="dm_people">—</span></div>
                <div class="detail-field"><span class="detail-field-label">Number of Adults</span><span class="detail-field-value" id="dm_adults">—</span></div>
                <div class="detail-field"><span class="detail-field-label">Menu Needed</span><span class="detail-field-value" id="dm_menu">—</span></div>
              </div>
            </div>

            <div class="detail-section">
              <div class="detail-section-title"><i data-lucide="languages"></i> Language Preference</div>
              <div id="dm_lang_tags" class="detail-tags"></div>
            </div>

            <div class="detail-section" id="dm_note_section" style="display:none">
              <div class="detail-section-title"><i data-lucide="message-square"></i> Team Note</div>
              <div class="detail-team-note" id="dm_note">—</div>
            </div>

          </div>

          <div class="detail-foot">
            <button type="button" class="btn-detail-close" onclick="closeDetailModal()">Close</button>
          </div>

        </div>
      </div>

      <?php if($flash): ?>
        <div class="flash flash-<?= e($flash['type']) ?>">
          <i data-lucide="<?= $flash['type']==='success' ? 'circle-check' : 'triangle-alert' ?>"></i>
          <span><?= e($flash['message']) ?></span>
        </div>
      <?php endif; ?>

      <div class="bk-page">
        <header class="bk-hero">
          <h1 class="bk-title">Bookings</h1>
        </header>

        <div class="filter-bar bk-filters">
          <div class="filter-tabs">
            <?php
            $tab_labels = ['all'=>'All','pending'=>'Pending','under_review'=>'Under Review','completed'=>'Completed','hold'=>'On Hold','approved'=>'Approved','rejected'=>'Rejected','cancelled'=>'Cancelled'];
            foreach($tab_labels as $key => $label):
              $cnt = $counts[$key] ?? 0;
              if ($key !== 'all' && $cnt === 0) continue;
            ?>
              <a href="?status=<?= $key ?>" class="filter-tab <?= $filter===$key ? 'active':'' ?>">
                <?= $label ?> <span class="filter-count"><?= $cnt ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>

        <section class="bk-list" aria-label="Bookings table">
          <header class="bk-list-head">
            <h2>Requests</h2>
            <span><?= count($bookings) ?> shown<?= $filter !== 'all' ? ' · ' . e(str_replace('_', ' ', $filter)) : '' ?></span>
          </header>

          <?php if(empty($bookings)): ?>
            <div class="bk-empty">
              <i data-lucide="calendar-x"></i>
              <h4>No bookings</h4>
              <p><?= $filter !== 'all' ? 'Nothing matches this filter.' : "You haven't made any bookings yet." ?></p>
              <?php if($filter === 'all'): ?>
                <p style="margin-top:14px"><a href="<?= BASE_URL ?>/book" class="btn btn-navy"><i data-lucide="plus"></i> Book a Service</a></p>
              <?php endif; ?>
            </div>
          <?php else: ?>
            <div class="bk-table-wrap">
              <table class="bk-table">
                <thead>
                  <tr>
                    <th class="bk-col-service">Service</th>
                    <th class="bk-col-place">Location</th>
                    <th class="bk-col-date">Date</th>
                    <th class="bk-col-status">Status</th>
                    <th class="bk-col-actions"></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach($bookings as $b):
                    $sc = $status_config[$b['status']] ?? $status_config['pending'];

                    $svc_names = [];
                    if (!empty($b['selected_services'])) {
                        $svc_ids = explode(',', $b['selected_services']);
                        $svc_result = $conn->query("SELECT name FROM services WHERE id IN (".implode(',', array_map('intval',$svc_ids)).")");
                        while($sv = $svc_result->fetch_assoc()) $svc_names[] = $sv['name'];
                    }
                    if (empty($svc_names)) $svc_names[] = $b['service_name'];

                    $checklist = [];
                    if ($b['outdoor_areas']) $checklist[] = ['yes', 'Outdoor areas'];
                    if ($b['has_car'])       $checklist[] = ['yes', 'Car cleaning'];
                    if ($b['has_pool'])      $checklist[] = ['yes', 'Has pool'];
                    if ($b['dish_washing'])  $checklist[] = ['yes', 'Dish washing'];
                    if ($b['has_pets'])      $checklist[] = ['yes', 'Pets'];
                    if ($b['laundry'])       $checklist[] = ['yes', 'Laundry & ironing'];

                    $accomm = '—';
                    if ($b['live_in'])  $accomm = 'Live In';
                    if ($b['live_out']) $accomm = 'Live Out' . ($b['living_area'] ? ' — '.$b['living_area'] : '');

                    $svc_icon = svc_lucide_icon($svc_names[0]);
                    $created_ts = strtotime($b['created_at']);
                    $day_key = date('Y-m-d', $created_ts);
                    if ($day_key === date('Y-m-d')) $date_label = date('H:i', $created_ts);
                    elseif ($day_key === date('Y-m-d', strtotime('-1 day'))) $date_label = 'Yesterday';
                    elseif (date('Y', $created_ts) === date('Y')) $date_label = date('j M', $created_ts);
                    else $date_label = date('j M Y', $created_ts);
                    $place = $b['neighbourhood'] ?: ($b['location'] ?: '—');
                    $svc_line = implode(' + ', $svc_names);

                    $modal = json_encode([
                      'id'                => $b['id'],
                      'service_name'      => $svc_line,
                      'service_icon'      => $svc_icon,
                      'status'            => $b['status'],
                      'status_label'      => $sc[0],
                      'status_icon'       => $sc[2],
                      'status_class'      => $sc[1],
                      'services'          => $svc_names,
                      'frequency'         => $b['frequency']    ?: '—',
                      'duration'          => $b['duration']     ?: '—',
                      'neighbourhood'     => $b['neighbourhood'] ?: '—',
                      'accomm'            => $accomm,
                      'team_name'         => $b['team_name']   ?: 'Pending assignment',
                      'agent_notes'       => $b['agent_notes']  ?? '',
                      'rooms'             => $b['rooms']         ?: '—',
                      'checklist'         => $checklist,
                      'chef_type'         => $b['chef_type']    ?: '',
                      'num_people'        => $b['num_people']   ?: '—',
                      'num_adults'        => $b['num_adults']   ?: '—',
                      'needs_menu'        => $b['needs_menu']   ? 'Yes' : 'No',
                      'languages'         => $b['languages']    ?: '',
                      'created_at'        => date('d M Y', $created_ts),
                      'has_cleaning'      => (in_array(6, array_map('intval', explode(',', $b['selected_services'] ?: '0'))) || in_array(7, array_map('intval', explode(',', $b['selected_services'] ?: '0')))),
                      'has_chef'          => in_array(9, array_map('intval', explode(',', $b['selected_services'] ?: '0'))),
                    ], JSON_HEX_QUOT | JSON_HEX_TAG);
                  ?>
                    <tr class="bk-tr<?= $b['status'] === 'pending' ? ' is-unread' : '' ?>">
                      <td class="bk-col-service">
                        <button type="button" class="bk-cell-link" onclick='openDetailModal(<?= $modal ?>)'>
                          <span class="bk-svc"><?= e($svc_line) ?></span>
                        </button>
                      </td>
                      <td class="bk-col-place"><span class="bk-place"><?= e($place) ?></span></td>
                      <td class="bk-col-date"><time datetime="<?= e(date('c', $created_ts)) ?>"><?= e($date_label) ?></time></td>
                      <td class="bk-col-status">
                        <span class="bk-status-chip <?= e($sc[1]) ?>"><?= e($sc[0]) ?></span>
                      </td>
                      <td class="bk-col-actions">
                        <div class="bk-actions">
                          <button type="button" class="bk-icon-btn view" title="View" onclick='openDetailModal(<?= $modal ?>)'><i data-lucide="eye"></i></button>
                          <?php if($b['status']==='pending'): ?>
                            <button type="button" class="bk-icon-btn no" title="Cancel" onclick="askCancel(<?= (int)$b['id'] ?>)"><i data-lucide="ban"></i></button>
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

<script>
function refreshIcons(){ if(window.lucide) lucide.createIcons(); }

// ── CANCEL MODAL ──────────────────────────────────────────────
function askCancel(id){document.getElementById('cancelBookingId').value=id;document.getElementById('cancelModal').classList.add('open');document.body.style.overflow='hidden';}
function closeCancelModal(){document.getElementById('cancelModal').classList.remove('open');document.body.style.overflow='';}
function confirmCancel(){document.getElementById('cancelForm').submit();}
document.getElementById('cancelModal').addEventListener('click',function(e){if(e.target===this)closeCancelModal();});

function iconEl(name, cls){
  var i = document.createElement('i');
  i.setAttribute('data-lucide', name);
  if (cls) i.className = cls;
  return i;
}

// ── VIEW DETAILS MODAL ────────────────────────────────────────
function openDetailModal(d) {
  var ic = document.getElementById('dm_icon');
  ic.innerHTML = '';
  ic.appendChild(iconEl(d.service_icon || 'briefcase'));
  document.getElementById('dm_service').textContent = d.service_name;
  document.getElementById('dm_ref').textContent     = 'Booking #' + d.id + ' · Submitted ' + d.created_at;

  var pill = document.getElementById('dm_status_pill');
  pill.className = 'bk-status-chip ' + (d.status_class || 's-pending');
  pill.textContent = d.status_label || 'Pending';

  var stags = document.getElementById('dm_services_tags');
  stags.innerHTML = '';
  (d.services || [d.service_name]).forEach(function(s){
    var span = document.createElement('span');
    span.className = 'detail-tag';
    span.textContent = s;
    stags.appendChild(span);
  });

  document.getElementById('dm_frequency').textContent    = d.frequency    || '—';
  document.getElementById('dm_duration').textContent     = d.duration     || '—';
  document.getElementById('dm_neighbourhood').textContent= d.neighbourhood|| '—';
  document.getElementById('dm_submitted').textContent    = d.created_at;
  document.getElementById('dm_accomm').textContent       = d.accomm       || '—';
  document.getElementById('dm_team').textContent         = d.team_name;

  var cleanSec = document.getElementById('dm_cleaning_section');
  if (d.has_cleaning) {
    cleanSec.style.display = 'block';
    document.getElementById('dm_rooms').textContent = d.rooms || '—';
    var cl = document.getElementById('dm_checklist');
    cl.innerHTML = '';
    (d.checklist || []).forEach(function(item){
      var div = document.createElement('div');
      div.className = 'detail-check';
      div.appendChild(iconEl('circle-check'));
      div.appendChild(document.createTextNode(item[1]));
      cl.appendChild(div);
    });
    if (!d.checklist || !d.checklist.length) {
      var div = document.createElement('div');
      div.className = 'detail-check';
      div.appendChild(iconEl('minus', 'muted'));
      div.appendChild(document.createTextNode('No extras selected'));
      cl.appendChild(div);
    }
  } else {
    cleanSec.style.display = 'none';
  }

  var chefSec = document.getElementById('dm_chef_section');
  if (d.has_chef && d.chef_type) {
    chefSec.style.display = 'block';
    document.getElementById('dm_chef_type').textContent = d.chef_type === 'events' ? 'Chef for Events' : 'Chef/Cook for Home';
    document.getElementById('dm_people').textContent    = d.num_people || '—';
    document.getElementById('dm_adults').textContent    = d.num_adults || '—';
    document.getElementById('dm_menu').textContent      = d.needs_menu || '—';
  } else {
    chefSec.style.display = 'none';
  }

  var ltags = document.getElementById('dm_lang_tags');
  ltags.innerHTML = '';
  if (d.languages) {
    d.languages.split(',').forEach(function(l){
      l = l.trim();
      if (!l) return;
      var span = document.createElement('span');
      span.className = 'detail-tag';
      span.textContent = l;
      ltags.appendChild(span);
    });
  } else {
    ltags.innerHTML = '<span class="detail-empty">No preference specified</span>';
  }

  if (d.agent_notes) {
    document.getElementById('dm_note').textContent = d.agent_notes;
    document.getElementById('dm_note_section').style.display = 'block';
  } else {
    document.getElementById('dm_note_section').style.display = 'none';
  }

  document.getElementById('detailModal').classList.add('open');
  document.body.style.overflow = 'hidden';
  refreshIcons();
}

function closeDetailModal(){
  document.getElementById('detailModal').classList.remove('open');
  document.body.style.overflow = '';
}
function handleOverlay(e){
  if(e.target===document.getElementById('detailModal')) closeDetailModal();
}
</script>
<?php include __DIR__ . '/../includes/dash-end.php'; ?>
