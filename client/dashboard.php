<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

requireRole('client');

$user_id   = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];

$stmt = $conn->prepare("SELECT COUNT(*) FROM bookings WHERE client_id = ?");
$stmt->bind_param('i', $user_id); $stmt->execute();
$total_bookings = $stmt->get_result()->fetch_row()[0];

$stmt = $conn->prepare("SELECT COUNT(*) FROM bookings WHERE client_id = ? AND status = 'pending'");
$stmt->bind_param('i', $user_id); $stmt->execute();
$pending = $stmt->get_result()->fetch_row()[0];

$stmt = $conn->prepare("SELECT COUNT(*) FROM bookings WHERE client_id = ? AND status = 'under_review'");
$stmt->bind_param('i', $user_id); $stmt->execute();
$under_review = $stmt->get_result()->fetch_row()[0];

$stmt = $conn->prepare("SELECT COUNT(*) FROM bookings WHERE client_id = ? AND status = 'completed'");
$stmt->bind_param('i', $user_id); $stmt->execute();
$completed = $stmt->get_result()->fetch_row()[0];

$stmt = $conn->prepare("
    SELECT b.*, s.name AS service_name, s.icon AS service_icon
    FROM bookings b
    JOIN services s ON b.service_id = s.id
    WHERE b.client_id = ?
    ORDER BY b.created_at DESC
    LIMIT 5
");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$recent_bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$notif_count = unreadNotifCount();
$stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$mark = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
$mark->bind_param('i', $user_id);
$mark->execute();

$flash = flashGet();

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

$page_title    = 'Dashboard';
include __DIR__ . '/../includes/dash-head.php';
?>
<style>
.success-banner{background:var(--success-bg);border:none;border-radius:var(--radius);padding:14px 18px;margin-bottom:20px;display:flex;align-items:center;gap:14px;animation:slideDown .35s ease both;backdrop-filter:blur(14px)}
.success-banner-icon{width:38px;height:38px;border-radius:50%;background:rgba(16,185,129,.22);color:#6EE7B7;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.success-banner-icon i{width:18px;height:18px}
.success-banner-body{flex:1;min-width:0}
.success-banner-body strong{display:block;font-size:.9rem;font-weight:700;color:#6EE7B7;margin-bottom:2px}
.success-banner-body span{font-size:.82rem;color:#6EE7B7}
.success-banner-close{background:none;border:none;cursor:pointer;color:#6EE7B7;padding:4px;display:flex;opacity:.7}
.success-banner-close:hover{opacity:1}
.success-banner-close i{width:18px;height:18px}
@keyframes slideDown{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
</style>
<?php
echo '</head><body>';
$dash_role     = 'client';
$dash_page     = 'dashboard';
$page_heading  = 'Dashboard';
$user_name     = $_SESSION['user_name'];
$badge_pending = (int)$pending;
include __DIR__ . '/../includes/dash-sidebar.php';
?>

      <?php if($flash): ?>
        <div class="flash flash-<?= e($flash['type']) ?>">
          <i data-lucide="<?= $flash['type']==='success' ? 'circle-check' : 'triangle-alert' ?>"></i>
          <span><?= e($flash['message']) ?></span>
        </div>
      <?php endif; ?>

      <!-- BOOKING SUCCESS BANNER -->
      <?php if (!empty($_SESSION['booking_success'])): ?>
        <?php unset($_SESSION['booking_success']); ?>
        <div class="success-banner" id="bookingSuccessBanner">
          <div class="success-banner-icon"><i data-lucide="check"></i></div>
          <div class="success-banner-body">
            <strong>Booking submitted successfully</strong>
            <span>Our team will review your request and contact you shortly via phone or email.</span>
          </div>
          <button type="button" class="success-banner-close" onclick="dismissSuccess()" title="Dismiss" aria-label="Dismiss"><i data-lucide="x"></i></button>
        </div>
      <?php endif; ?>

      <header class="bk-hero">
        <h1 class="bk-title">Home</h1>
      </header>

      <!-- STATS -->
      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-top"><div class="stat-icon"><i data-lucide="layers"></i></div></div>
          <div class="stat-num"><?= $total_bookings ?></div>
          <div class="stat-label">Total Bookings</div>
        </div>
        <div class="stat-card">
          <div class="stat-top"><div class="stat-icon"><i data-lucide="clock"></i></div></div>
          <div class="stat-num"><?= $pending ?></div>
          <div class="stat-label">Pending Review</div>
        </div>
        <div class="stat-card">
          <div class="stat-top"><div class="stat-icon"><i data-lucide="search"></i></div></div>
          <div class="stat-num"><?= $under_review ?></div>
          <div class="stat-label">Under Review</div>
        </div>
        <div class="stat-card">
          <div class="stat-top"><div class="stat-icon"><i data-lucide="circle-check"></i></div></div>
          <div class="stat-num"><?= $completed ?></div>
          <div class="stat-label">Completed</div>
        </div>
      </div>

      <!-- QUICK ACTIONS -->
      <div class="quick-actions">
        <a href="<?= BASE_URL ?>/book" class="quick-btn">
          <span class="quick-btn-icon"><i data-lucide="clipboard-list"></i></span>
          <span class="quick-btn-label">Book a Service</span>
        </a>
        <a href="<?= BASE_URL ?>/my-bookings" class="quick-btn">
          <span class="quick-btn-icon"><i data-lucide="folder"></i></span>
          <span class="quick-btn-label">My Bookings</span>
        </a>
        <a href="<?= BASE_URL ?>/profile" class="quick-btn">
          <span class="quick-btn-icon"><i data-lucide="user"></i></span>
          <span class="quick-btn-label">My Profile</span>
        </a>
      </div>

      <!-- RECENT BOOKINGS + NOTIFICATIONS -->
      <div class="two-col eq">
        <section class="rb-block" aria-label="Recent bookings">
          <div class="rb-head">
            <h2>Recent Bookings</h2>
            <a href="<?= BASE_URL ?>/my-bookings">View all</a>
          </div>
          <div class="rb-group">
            <?php if (empty($recent_bookings)): ?>
              <div class="rb-empty">
                <i data-lucide="clipboard-list"></i>
                <h4>No bookings yet</h4>
                <p>Book a service to get started.</p>
                <a href="<?= BASE_URL ?>/book" class="btn btn-navy"><i data-lucide="plus"></i> Book</a>
              </div>
            <?php else: ?>
              <?php foreach ($recent_bookings as $b):
                $labels = [
                  'pending'=>['Pending','s-pending'],'under_review'=>['Under Review','s-under_review'],
                  'completed'=>['Completed','s-completed'],'hold'=>['On Hold','s-hold'],
                  'approved'=>['Approved','s-approved'],
                  'rejected'=>['Rejected','s-rejected'],'cancelled'=>['Cancelled','s-cancelled'],
                ];
                $l = $labels[$b['status']] ?? [$b['status'],'s-pending'];
                $href = BASE_URL . '/my-bookings';
                $ts = strtotime($b['start_date'] ?: $b['created_at']);
                $day = date('Y-m-d', $ts);
                if ($day === date('Y-m-d')) $when = 'Today';
                elseif ($day === date('Y-m-d', strtotime('-1 day'))) $when = 'Yesterday';
                elseif (date('Y', $ts) === date('Y')) $when = date('j M', $ts);
                else $when = date('j M Y', $ts);
              ?>
                <a class="rb-row" href="<?= e($href) ?>">
                  <span class="rb-ico"><i data-lucide="<?= svc_lucide_icon($b['service_name']) ?>"></i></span>
                  <span class="rb-body">
                    <strong><?= e($b['service_name']) ?></strong>
                    <span><?= e($b['location'] ?: '—') ?></span>
                  </span>
                  <span class="rb-meta">
                    <time datetime="<?= e(date('Y-m-d', $ts)) ?>"><?= e($when) ?></time>
                    <span class="bk-status-chip <?= e($l[1]) ?>"><?= e($l[0]) ?></span>
                  </span>
                </a>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </section>

        <?php
          $nt_empty_copy = 'Updates about your bookings will show up here.';
          include __DIR__ . '/../includes/dash-notifications.php';
        ?>
      </div>

<script>
function dismissSuccess(){
  var el=document.getElementById('bookingSuccessBanner');
  if(el){
    el.style.transition='opacity .3s ease, transform .3s ease';
    el.style.opacity='0';
    el.style.transform='translateY(-8px)';
    setTimeout(function(){el.remove();},300);
  }
}
(function(){
  var el=document.getElementById('bookingSuccessBanner');
  if(el) setTimeout(dismissSuccess, 8000);
})();
</script>
<?php include __DIR__ . '/../includes/dash-end.php'; ?>
