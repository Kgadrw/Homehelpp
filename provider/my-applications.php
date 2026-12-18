<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

requireRole('provider');

$user_id   = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];

// ── FILTER ────────────────────────────────────────────────────
$filter = $_GET['status'] ?? 'all';
$allowed_filters = ['all','pending','under_review','approved','rejected','cancelled'];
if (!in_array($filter, $allowed_filters)) $filter = 'all';

// ── COUNT PER STATUS ──────────────────────────────────────────
$count_stmt = $conn->prepare("SELECT status, COUNT(*) as cnt FROM job_applications WHERE provider_id = ? GROUP BY status");
$count_stmt->bind_param('i', $user_id);
$count_stmt->execute();
$counts_raw = $count_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$counts = ['all' => 0];
foreach ($counts_raw as $row) {
    $counts[$row['status']] = (int)$row['cnt'];
    $counts['all'] += (int)$row['cnt'];
}

// ── FETCH APPLICATIONS ────────────────────────────────────────
$where  = "WHERE ja.provider_id = ?";
$params = [$user_id];
$types  = 'i';
if ($filter !== 'all') { $where .= " AND ja.status = ?"; $params[] = $filter; $types .= 's'; }

$stmt = $conn->prepare("
    SELECT ja.*, s.name AS service_name, s.icon AS service_icon,
           u.name AS agent_name
    FROM job_applications ja
    JOIN services s ON ja.service_id = s.id
    LEFT JOIN users u ON ja.agent_id = u.id
    $where
    ORDER BY ja.created_at DESC
");
$stmt->bind_param($types, ...$params);
$stmt->execute();
$applications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$flash = flashGet();
$notif_count = unreadNotifCount();

// [label, css class, lucide icon]
$status_config = [
    'pending'      => ['Pending',      's-pending',      'clock'],
    'under_review' => ['Under Review', 's-under_review', 'search'],
    'approved'     => ['Approved',     's-approved',     'check-circle-2'],
    'rejected'     => ['Rejected',     's-rejected',     'x-circle'],
    'cancelled'    => ['Cancelled',    's-cancelled',    'ban'],
];

// Map a service name to a Lucide icon
if (!function_exists('svc_icon')) {
    function svc_icon($name) {
        $n = strtolower((string)$name);
        if (strpos($n,'chef') !== false || strpos($n,'cook') !== false) return 'chef-hat';
        if (strpos($n,'clean') !== false)                               return 'sparkles';
        if (strpos($n,'house') !== false)                               return 'house';
        if (strpos($n,'laundry') !== false)                             return 'shirt';
        if (strpos($n,'garden') !== false)                              return 'flower-2';
        if (strpos($n,'nanny') !== false || strpos($n,'child') !== false) return 'baby';
        return 'briefcase';
    }
}

// ── SHELL VARS ────────────────────────────────────────────────
$page_title          = 'My Applications';
$dash_role           = 'provider';
$dash_page           = 'applications';
$page_heading        = 'My Applications';
$topbar_action_href  = BASE_URL . '/apply';
$topbar_action_label = 'New Application';
$topbar_action_icon  = 'plus';
?>
<?php include __DIR__ . '/../includes/dash-head.php'; ?>
<style>
/* Modal-only styles (list UI uses shared bk-* from dash.css) */
.modal-box{background:var(--surface);border-radius:18px;max-width:560px;width:100%;box-shadow:0 24px 80px rgba(0,0,0,.22);overflow:hidden;max-height:90vh;display:flex;flex-direction:column;color:var(--text)}
.modal-head{background:var(--surface);padding:18px 20px 12px;display:flex;align-items:center;justify-content:space-between;flex-shrink:0;border-bottom:.5px solid var(--line)}
.modal-head-left{display:flex;align-items:center;gap:14px;min-width:0}
.modal-service-icon{width:42px;height:42px;border-radius:11px;background:linear-gradient(180deg,#5ac8fa,#007aff);color:#fff;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.modal-service-icon i,.modal-service-icon svg.lucide{width:20px;height:20px;stroke:#fff;color:#fff}
.modal-service-name{font-size:1.02rem;font-weight:800;color:var(--text);letter-spacing:-.02em}
.modal-app-ref{font-size:.75rem;color:var(--muted);margin-top:2px}
.modal-close{width:34px;height:34px;border-radius:50%;background:rgba(118,118,128,.12);border:none;color:var(--muted);cursor:pointer;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.modal-close:hover{background:rgba(118,118,128,.2);color:var(--text)}
.modal-close i,.modal-close svg.lucide{width:16px;height:16px}
.modal-body{padding:18px 20px;overflow-y:auto;flex:1;background:var(--bg)}
.modal-status-row{display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;padding-bottom:12px;border-bottom:.5px solid var(--line)}
.modal-status-label{font-size:.78rem;font-weight:600;color:var(--muted)}
.modal-section{margin-bottom:18px}
.modal-section-title{display:flex;align-items:center;gap:6px;font-size:.68rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);margin-bottom:10px;padding-bottom:6px;border-bottom:.5px solid var(--line)}
.modal-section-title i,.modal-section-title svg.lucide{width:13px;height:13px}
.modal-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.modal-field{display:flex;flex-direction:column;gap:3px}
.modal-field-label{display:inline-flex;align-items:center;gap:5px;font-size:.7rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.05em}
.modal-field-label i,.modal-field-label svg.lucide{width:12px;height:12px}
.modal-field-value{font-size:.88rem;font-weight:600;color:var(--text)}
.modal-text-block{font-size:.86rem;color:var(--text);line-height:1.65;background:var(--surface);border-radius:12px;padding:12px 14px;white-space:pre-line;box-shadow:inset 0 0 0 .5px var(--line)}
.modal-agent-note{background:var(--surface);border-radius:12px;padding:12px 14px;font-size:.85rem;color:#c93400;font-style:italic;box-shadow:inset 0 0 0 .5px var(--line)}
.modal-foot{padding:12px 20px;border-top:.5px solid var(--line);display:flex;justify-content:flex-end;flex-shrink:0;background:var(--surface)}
@media(max-width:480px){.modal-grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<?php include __DIR__ . '/../includes/dash-sidebar.php'; ?>

<?php if($flash): ?>
  <div class="flash flash-<?= $flash['type']==='success' ? 'success' : 'error' ?>">
    <i data-lucide="<?= $flash['type']==='success' ? 'circle-check' : 'triangle-alert' ?>"></i>
    <span><?= e($flash['message']) ?></span>
  </div>
<?php endif; ?>

<div class="bk-page">
  <header class="bk-hero">
    <h1 class="bk-title">Applications</h1>
  </header>

  <div class="filter-bar bk-filters">
    <div class="filter-tabs">
      <?php
      $tabs = ['all'=>'All','pending'=>'Pending','under_review'=>'Under Review','approved'=>'Approved','rejected'=>'Rejected','cancelled'=>'Cancelled'];
      foreach ($tabs as $k => $lbl):
        $cnt = $counts[$k] ?? 0;
        if ($k !== 'all' && $cnt === 0) continue;
      ?>
        <a href="?status=<?= $k ?>" class="filter-tab <?= $filter===$k ? 'active':'' ?>">
          <?= $lbl ?> <span class="filter-count"><?= $cnt ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <section class="bk-list" aria-label="Applications table">
    <header class="bk-list-head">
      <h2>Applications</h2>
      <span><?= count($applications) ?> shown<?= $filter !== 'all' ? ' · ' . e(str_replace('_', ' ', $filter)) : '' ?></span>
    </header>

    <?php if(empty($applications)): ?>
      <div class="bk-empty">
        <i data-lucide="folder-open"></i>
        <h4>No applications</h4>
        <p><?= $filter !== 'all' ? 'Nothing matches this filter.' : "You haven't applied for any jobs yet." ?></p>
        <?php if($filter === 'all'): ?>
          <p style="margin-top:14px"><a href="<?= BASE_URL ?>/apply" class="btn btn-navy">Apply for a Job <i data-lucide="arrow-right"></i></a></p>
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
            <?php foreach($applications as $ap):
              $sc = $status_config[$ap['status']] ?? $status_config['pending'];
              $created_ts = strtotime($ap['created_at']);
              $day_key = date('Y-m-d', $created_ts);
              if ($day_key === date('Y-m-d')) $date_label = date('H:i', $created_ts);
              elseif ($day_key === date('Y-m-d', strtotime('-1 day'))) $date_label = 'Yesterday';
              elseif (date('Y', $created_ts) === date('Y')) $date_label = date('j M', $created_ts);
              else $date_label = date('j M Y', $created_ts);
              $place = trim(($ap['location'] ?? '') . (!empty($ap['district']) ? ', ' . $ap['district'] : ''));
              if ($place === '') $place = '—';
              $modal_data = json_encode([
                'id'           => $ap['id'],
                'service_name' => $ap['service_name'],
                'service_icon' => svc_icon($ap['service_name']),
                'status'       => $ap['status'],
                'status_label' => $sc[0],
                'status_icon'  => $sc[2],
                'status_class' => $sc[1],
                'location'     => $ap['location'],
                'district'     => $ap['district'] ?? '',
                'availability' => $ap['availability'] ?? '—',
                'experience'   => $ap['experience'] ?? '—',
                'bio'          => $ap['bio'] ?? '',
                'languages'    => $ap['languages'] ?? '—',
                'expected_pay' => $ap['expected_pay'] ?? '—',
                'agent_name'   => $ap['agent_name'] ?? 'Pending',
                'agent_notes'  => $ap['agent_notes'] ?? '',
                'created_at'   => date('d M Y', $created_ts),
              ], JSON_HEX_QUOT | JSON_HEX_TAG);
            ?>
              <tr class="bk-tr<?= $ap['status'] === 'pending' ? ' is-unread' : '' ?>">
                <td class="bk-col-service">
                  <button type="button" class="bk-cell-link" onclick="openModal(<?= htmlspecialchars($modal_data, ENT_QUOTES) ?>)">
                    <span class="bk-svc"><?= e($ap['service_name']) ?></span>
                  </button>
                </td>
                <td class="bk-col-place"><span class="bk-place"><?= e($place) ?></span></td>
                <td class="bk-col-date"><time datetime="<?= e(date('c', $created_ts)) ?>"><?= e($date_label) ?></time></td>
                <td class="bk-col-status">
                  <span class="bk-status-chip <?= e($sc[1]) ?>"><?= e($sc[0]) ?></span>
                </td>
                <td class="bk-col-actions">
                  <div class="bk-actions">
                    <button type="button" class="bk-icon-btn view" title="View" onclick="openModal(<?= htmlspecialchars($modal_data, ENT_QUOTES) ?>)"><i data-lucide="eye"></i></button>
                    <?php if($ap['status']==='rejected'): ?>
                      <a class="bk-icon-btn ok" href="<?= BASE_URL ?>/apply" title="Apply again"><i data-lucide="refresh-cw"></i></a>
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

<!-- APPLICATION DETAILS MODAL -->
<div class="modal-overlay" id="detailModal" onclick="handleOverlayClick(event)">
  <div class="modal-box">
    <div class="modal-head">
      <div class="modal-head-left">
        <div class="modal-service-icon" id="mIcon"><i data-lucide="briefcase"></i></div>
        <div>
          <div class="modal-service-name" id="mService">Service</div>
          <div class="modal-app-ref" id="mRef">Application #</div>
        </div>
      </div>
      <button type="button" class="modal-close" onclick="closeModal()" aria-label="Close"><i data-lucide="x"></i></button>
    </div>
    <div class="modal-body">
      <div class="modal-status-row">
        <span class="modal-status-label">Current Status</span>
        <span class="bk-status-chip" id="mStatusPill"></span>
      </div>
      <div class="modal-section">
        <div class="modal-section-title"><i data-lucide="clipboard-list"></i> Application Details</div>
        <div class="modal-grid">
          <div class="modal-field">
            <span class="modal-field-label"><i data-lucide="map-pin"></i> Location</span>
            <span class="modal-field-value" id="mLocation">—</span>
          </div>
          <div class="modal-field">
            <span class="modal-field-label"><i data-lucide="map"></i> District</span>
            <span class="modal-field-value" id="mDistrict">—</span>
          </div>
          <div class="modal-field">
            <span class="modal-field-label"><i data-lucide="clock"></i> Availability</span>
            <span class="modal-field-value" id="mAvailability">—</span>
          </div>
          <div class="modal-field">
            <span class="modal-field-label"><i data-lucide="wallet"></i> Expected Pay</span>
            <span class="modal-field-value" id="mPay">—</span>
          </div>
          <div class="modal-field">
            <span class="modal-field-label"><i data-lucide="languages"></i> Languages</span>
            <span class="modal-field-value" id="mLanguages">—</span>
          </div>
          <div class="modal-field">
            <span class="modal-field-label"><i data-lucide="user"></i> Assigned Agent</span>
            <span class="modal-field-value" id="mAgent">Pending</span>
          </div>
          <div class="modal-field">
            <span class="modal-field-label"><i data-lucide="calendar"></i> Submitted On</span>
            <span class="modal-field-value" id="mDate">—</span>
          </div>
        </div>
      </div>
      <div class="modal-section">
        <div class="modal-section-title"><i data-lucide="briefcase"></i> Work Experience</div>
        <div class="modal-text-block" id="mExperience">—</div>
      </div>
      <div class="modal-section" id="mBioSection">
        <div class="modal-section-title"><i data-lucide="user-round"></i> About Me</div>
        <div class="modal-text-block" id="mBio">—</div>
      </div>
      <div class="modal-section" id="mNoteSection" style="display:none">
        <div class="modal-section-title"><i data-lucide="message-square"></i> Agent Note</div>
        <div class="modal-agent-note" id="mNote"></div>
      </div>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn-submit" onclick="closeModal()">Close</button>
    </div>
  </div>
</div>

<script>
function openModal(data){
  document.getElementById('mIcon').innerHTML         = '<i data-lucide="' + data.service_icon + '"></i>';
  document.getElementById('mService').textContent    = data.service_name;
  document.getElementById('mRef').textContent        = 'Application #' + data.id + ' · ' + data.created_at;
  document.getElementById('mLocation').textContent   = data.location;
  document.getElementById('mDistrict').textContent   = data.district || '—';
  document.getElementById('mAvailability').textContent = data.availability;
  document.getElementById('mPay').textContent        = data.expected_pay || '—';
  document.getElementById('mLanguages').textContent  = data.languages || '—';
  document.getElementById('mAgent').textContent      = data.agent_name;
  document.getElementById('mDate').textContent       = data.created_at;
  document.getElementById('mExperience').textContent = data.experience;
  if(data.bio){
    document.getElementById('mBio').textContent = data.bio;
    document.getElementById('mBioSection').style.display = 'block';
  } else {
    document.getElementById('mBioSection').style.display = 'none';
  }
  if(data.agent_notes){
    document.getElementById('mNote').textContent = data.agent_notes;
    document.getElementById('mNoteSection').style.display = 'block';
  } else {
    document.getElementById('mNoteSection').style.display = 'none';
  }
  var pill = document.getElementById('mStatusPill');
  pill.className = 'bk-status-chip ' + (data.status_class || 's-pending');
  pill.textContent = data.status_label || 'Pending';
  if(window.lucide) lucide.createIcons();
  document.getElementById('detailModal').classList.add('open');
  document.body.style.overflow = 'hidden';
}
function closeModal(){
  document.getElementById('detailModal').classList.remove('open');
  document.body.style.overflow = '';
}
function handleOverlayClick(e){
  if(e.target === document.getElementById('detailModal')) closeModal();
}
document.addEventListener('keydown',function(e){ if(e.key==='Escape') closeModal(); });
</script>

<?php include __DIR__ . '/../includes/dash-end.php'; ?>
