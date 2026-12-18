<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

requireRole('admin');

if (!$conn) {
    http_response_code(500);
    exit('Database unavailable.');
}

$admin_name = $_SESSION['user_name'] ?? 'Admin';
hh_ensure_contact_chat_schema($conn);

$hh_count = static function ($conn, string $sql): int {
    $res = @$conn->query($sql);
    if (!$res) return 0;
    $row = $res->fetch_row();
    return (int)($row[0] ?? 0);
};
$hh_rows = static function ($conn, string $sql): array {
    $res = @$conn->query($sql);
    if (!$res) return [];
    return $res->fetch_all(MYSQLI_ASSOC) ?: [];
};

// ── STATS ─────────────────────────────────────────────────────
$role_counts = [];
$stmt = @$conn->prepare('SELECT role, COUNT(*) as cnt FROM users GROUP BY role');
if ($stmt && $stmt->execute()) {
    $res = $stmt->get_result();
    $roles_raw = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    foreach ($roles_raw as $r) $role_counts[$r['role']] = $r['cnt'];
}

$stats['total_clients']   = $role_counts['client']   ?? 0;
$stats['total_providers'] = $role_counts['provider']  ?? 0;
$stats['total_agents']    = $role_counts['agent']     ?? 0;
$stats['total_users']     = array_sum($role_counts);

$booking_counts = [];
foreach ($hh_rows($conn, 'SELECT status, COUNT(*) as cnt FROM bookings GROUP BY status') as $b) {
    $booking_counts[$b['status']] = $b['cnt'];
}

$stats['total_bookings']       = array_sum($booking_counts);
$stats['pending_bookings']     = $booking_counts['pending']      ?? 0;
$stats['under_review_bookings']= $booking_counts['under_review'] ?? 0;
$stats['completed_bookings']   = $booking_counts['completed']    ?? 0;

$stats['active_services'] = $hh_count($conn, "SELECT COUNT(*) FROM services WHERE status = 'active'");
$stats['new_users_month'] = $hh_count($conn, 'SELECT COUNT(*) FROM users WHERE MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())');
$stats['new_bookings_month'] = $hh_count($conn, 'SELECT COUNT(*) FROM bookings WHERE MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())');
$stats['pending_applications'] = $hh_count($conn, "SELECT COUNT(*) FROM job_applications WHERE status='pending'");

// ── CONTACT MESSAGES (count only) ────────────────────────────
$stats['unread_messages'] = 0;
$table_check = @$conn->query("SHOW TABLES LIKE 'contact_messages'");
if ($table_check && $table_check->num_rows > 0) {
    $msgRes = @$conn->query("SELECT COUNT(*) FROM contact_messages WHERE is_read=0 AND (direction='in' OR direction IS NULL OR direction='')");
    if (!$msgRes) {
        $msgRes = @$conn->query('SELECT COUNT(*) FROM contact_messages WHERE is_read=0');
    }
    if ($msgRes) {
        $row = $msgRes->fetch_row();
        $stats['unread_messages'] = (int)($row[0] ?? 0);
    }
}

// ── RECENT BOOKINGS ───────────────────────────────────────────
$recent_bookings = $hh_rows($conn, "
    SELECT b.id, b.status, b.created_at, b.start_date, b.location,
           s.name AS service_name, s.icon AS service_icon,
           u.name AS client_name, a.name AS agent_name
    FROM bookings b
    JOIN services s ON b.service_id = s.id
    JOIN users u    ON b.client_id  = u.id
    LEFT JOIN users a ON b.agent_id = a.id
    ORDER BY b.created_at DESC LIMIT 8
");

$recent_users = $hh_rows($conn, 'SELECT id, name, email, role, status, created_at FROM users ORDER BY created_at DESC LIMIT 6');

$service_stats = $hh_rows($conn, "
    SELECT s.name, s.icon, COUNT(b.id) as cnt
    FROM services s
    LEFT JOIN bookings b ON b.service_id = s.id
    WHERE s.status = 'active'
    GROUP BY s.id, s.name, s.icon
    ORDER BY cnt DESC
");
$max_service_cnt = max(array_column($service_stats, 'cnt') ?: [1]);

$flash = flashGet();
$notif_count = unreadNotifCount();
$badge_messages = (int)$stats['unread_messages'];

// ── SHELL ─────────────────────────────────────────────────────
$page_title   = 'Admin Dashboard';
$page_heading = 'Dashboard';
$dash_role    = 'admin';
$dash_page    = 'dashboard';
$user_name    = $admin_name;
include __DIR__ . '/../includes/dash-head.php';
?>
</head>
<body>
<?php include __DIR__ . '/../includes/dash-sidebar.php'; ?>

<?php if($flash): ?>
  <div class="flash flash-<?= e($flash['type']) ?>">
    <i data-lucide="<?= $flash['type']==='success' ? 'check-circle-2' : 'alert-triangle' ?>"></i>
    <span><?= e($flash['message']) ?></span>
  </div>
<?php endif; ?>

<header class="bk-hero">
  <h1 class="bk-title">Home</h1>
</header>

<!-- PRIMARY METRICS -->
<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon ic-blue"><i data-lucide="users"></i></div></div>
    <div class="stat-num"><?= $stats['total_users'] ?></div>
    <div class="stat-label">Total Users</div>
    <div class="stat-sub up">+<?= $stats['new_users_month'] ?> this month</div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon ic-amber"><i data-lucide="calendar-check"></i></div></div>
    <div class="stat-num"><?= $stats['total_bookings'] ?></div>
    <div class="stat-label">Total Bookings</div>
    <div class="stat-sub up">+<?= $stats['new_bookings_month'] ?> this month</div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon ic-red"><i data-lucide="clock"></i></div></div>
    <div class="stat-num"><?= $stats['pending_bookings'] ?></div>
    <div class="stat-label">Pending Bookings</div>
    <div class="stat-sub <?= $stats['pending_bookings'] > 0 ? 'warn':'up' ?>">
      <?= $stats['pending_bookings'] > 0 ? 'Needs review':'All clear' ?>
    </div>
  </div>
  <a class="stat-card" href="<?= BASE_URL ?>/admin/messages">
    <div class="stat-top"><div class="stat-icon ic-violet"><i data-lucide="mail"></i></div></div>
    <div class="stat-num"><?= $stats['unread_messages'] ?></div>
    <div class="stat-label">Unread Messages</div>
    <div class="stat-sub <?= $stats['unread_messages'] > 0 ? 'warn':'up' ?>">
      <?= $stats['unread_messages'] > 0 ? 'Open inbox' : 'All caught up' ?>
    </div>
  </a>
</div>

<!-- SECONDARY METRICS -->
<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon"><i data-lucide="home"></i></div></div>
    <div class="stat-num"><?= $stats['total_clients'] ?></div>
    <div class="stat-label">Clients</div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon ic-amber"><i data-lucide="briefcase"></i></div></div>
    <div class="stat-num"><?= $stats['total_providers'] ?></div>
    <div class="stat-label">Job Seekers</div>
    <div class="stat-sub <?= $stats['pending_applications'] > 0 ? 'warn':'up' ?>">
      <?= $stats['pending_applications'] > 0 ? $stats['pending_applications'].' pending applications':'No pending' ?>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon ic-green"><i data-lucide="search"></i></div></div>
    <div class="stat-num"><?= $stats['under_review_bookings'] ?></div>
    <div class="stat-label">Under Review</div>
    <div class="stat-sub <?= $stats['under_review_bookings'] > 0 ? 'warn':'up' ?>">
      <?= $stats['under_review_bookings'] > 0 ? 'Awaiting action':'All caught up' ?>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon ic-green"><i data-lucide="layers"></i></div></div>
    <div class="stat-num"><?= $stats['active_services'] ?></div>
    <div class="stat-label">Active Services</div>
    <div class="stat-sub up"><?= $stats['total_agents'] ?> team members</div>
  </div>
</div>

<!-- BOOKINGS BY SERVICE -->
<section class="bbs-panel mb" id="bookings-by-service">
  <div class="bbs-head">
    <h2 class="bbs-title">Services</h2>
    <a href="<?= BASE_URL ?>/admin/reports" class="bbs-link">Report <i data-lucide="chevron-right"></i></a>
  </div>

  <?php if (empty($service_stats)): ?>
    <div class="bbs-empty">
      <i data-lucide="layers"></i>
      <p>No active services yet</p>
    </div>
  <?php else: ?>
    <div class="bbs-hist" role="img" aria-label="Bookings by service">
      <?php foreach ($service_stats as $i => $ss):
        $h = $max_service_cnt > 0 ? round(($ss['cnt'] / $max_service_cnt) * 100) : 0;
        $share = $stats['total_bookings'] > 0 ? round(($ss['cnt'] / $stats['total_bookings']) * 100) : 0;
        $tone = ['blue','green','orange','purple','teal','pink'][$i % 6];
        $short = $ss['name'];
        if (strlen($short) > 12) $short = rtrim(substr($short, 0, 11)) . '…';
      ?>
        <div class="bbs-col tone-<?= e($tone) ?>" title="<?= e($ss['name']) ?>: <?= (int)$ss['cnt'] ?> (<?= (int)$share ?>%)">
          <strong class="bbs-val"><?= (int)$ss['cnt'] ?></strong>
          <div class="bbs-bar-wrap">
            <span class="bbs-bar" style="height:<?= max(8, (int)$h) ?>%"></span>
          </div>
          <span class="bbs-label"><?= e($short) ?></span>
          <em class="bbs-share"><?= (int)$share ?>%</em>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<!-- RECENT BOOKINGS + RECENT USERS -->
<div class="two-col side mb">
  <div class="card">
    <div class="card-header">
      <span class="card-title">Recent Bookings</span>
      <a href="<?= BASE_URL ?>/admin/bookings" class="card-link">View all</a>
    </div>
    <div class="table-wrap">
      <table class="data-table" style="min-width:560px">
        <thead>
          <tr><th>Client</th><th>Service</th><th>Date</th><th>Status</th><th>Action</th></tr>
        </thead>
        <tbody>
          <?php if(empty($recent_bookings)): ?>
            <tr><td colspan="5" class="empty-row">No bookings yet</td></tr>
          <?php else: ?>
            <?php foreach($recent_bookings as $b):
              $sc_map = ['pending'=>'s-pending','under_review'=>'s-under_review','completed'=>'s-completed','hold'=>'s-hold','approved'=>'s-approved','rejected'=>'s-rejected','cancelled'=>'s-cancelled'];
              $sc = $sc_map[$b['status']] ?? 's-pending';
              $label = ucfirst(str_replace('_',' ',$b['status']));
            ?>
              <tr>
                <td><div class="cell-user"><div class="cell-av"><?= e(strtoupper(substr($b['client_name'],0,1))) ?></div><span class="cell-name"><?= e(explode(' ',$b['client_name'])[0]) ?></span></div></td>
                <td><span class="service-chip"><i data-lucide="<?= e(serviceLucideIcon($b['service_icon'] ?? '', $b['service_name'] ?? '')) ?>"></i> <?= e($b['service_name']) ?></span></td>
                <td class="date-cell"><?= date('d M', strtotime($b['start_date'])) ?></td>
                <td><span class="status-pill <?= $sc ?>"><?= $label ?></span></td>
                <td><a href="<?= BASE_URL ?>/admin/bookings" class="act-btn">View</a></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <span class="card-title">Recent Users</span>
      <a href="<?= BASE_URL ?>/admin/users" class="card-link">View all</a>
    </div>
    <div>
      <?php if(empty($recent_users)): ?>
        <div class="empty-list">No users yet</div>
      <?php else: ?>
        <?php foreach($recent_users as $u): ?>
          <div class="user-row">
            <div class="cell-av av-<?= e($u['role']) ?>"><?= e(strtoupper(substr($u['name'],0,1))) ?></div>
            <div class="user-row-info">
              <div class="user-row-name"><?= e($u['name']) ?></div>
              <div class="user-row-email"><?= e($u['email']) ?></div>
            </div>
            <span class="role-badge rb-<?= e($u['role']) ?>"><?= $u['role']==='agent' ? 'Team' : ucfirst($u['role']) ?></span>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/dash-end.php'; ?>
