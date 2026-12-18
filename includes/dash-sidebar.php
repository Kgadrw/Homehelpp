<?php
/**
 * Shared dashboard sidebar + topbar open.
 * Expects:
 *   $dash_role   = client|provider|admin|agent
 *   $dash_page   = active key (dashboard|book|bookings|profile|apply|applications|users|services|team|reports|...)
 *   $user_name   = display name
 *   $page_heading = topbar title
 * Optional:
 *   $notif_count, $badge_pending
 *   $topbar_action_href, $topbar_action_label, $topbar_action_icon
 *   $page_sub = optional topbar subtitle
 */
$dash_role     = $dash_role ?? ($_SESSION['user_role'] ?? 'client');
$dash_page     = $dash_page ?? 'dashboard';
$user_name     = $user_name ?? ($_SESSION['user_name'] ?? 'User');
$page_heading  = $page_heading ?? 'Dashboard';
$page_sub      = $page_sub ?? '';
$notif_count   = (int)($notif_count ?? 0);
$badge_pending = (int)($badge_pending ?? 0);
$initial       = strtoupper(substr($user_name, 0, 1));

$role_labels = [
  'client'   => 'Client',
  'provider' => 'Job Seeker',
  'admin'    => 'Admin',
  'agent'    => 'Agent',
];
$role_label = $role_labels[$dash_role] ?? ucfirst($dash_role);

$nav = [];
if ($dash_role === 'client') {
  $nav = [
    ['key' => 'dashboard', 'href' => BASE_URL . '/dashboard', 'icon' => 'layout-dashboard', 'label' => 'Dashboard'],
    ['key' => 'book', 'href' => BASE_URL . '/book', 'icon' => 'clipboard-list', 'label' => 'Book a Service'],
    ['key' => 'bookings', 'href' => BASE_URL . '/my-bookings', 'icon' => 'folder', 'label' => 'My Bookings', 'badge' => $badge_pending],
    ['key' => 'profile', 'href' => BASE_URL . '/profile', 'icon' => 'user', 'label' => 'My Profile'],
    ['key' => 'faq', 'href' => BASE_URL . '/#faq', 'icon' => 'circle-help', 'label' => 'FAQ'],
  ];
  if (empty($topbar_action_href)) {
    $topbar_action_href  = BASE_URL . '/book';
    $topbar_action_label = 'Book Service';
    $topbar_action_icon  = 'plus';
  }
} elseif ($dash_role === 'provider') {
  $nav = [
    ['key' => 'dashboard', 'href' => BASE_URL . '/provider-dashboard', 'icon' => 'layout-dashboard', 'label' => 'Dashboard'],
    ['key' => 'apply', 'href' => BASE_URL . '/apply', 'icon' => 'file-plus', 'label' => 'Apply for a Job'],
    ['key' => 'applications', 'href' => BASE_URL . '/my-applications', 'icon' => 'folder', 'label' => 'My Applications', 'badge' => $badge_pending],
  ];
  if (empty($topbar_action_href)) {
    $topbar_action_href  = BASE_URL . '/apply';
    $topbar_action_label = 'Apply Now';
    $topbar_action_icon  = 'plus';
  }
} elseif ($dash_role === 'admin') {
  if (!isset($badge_messages) && !empty($conn)) {
    $tc = @$conn->query("SHOW TABLES LIKE 'contact_messages'");
    if ($tc && $tc->num_rows > 0) {
      $ur = @$conn->query("SELECT COUNT(*) FROM contact_messages WHERE is_read=0 AND (direction='in' OR direction IS NULL OR direction='')");
      if (!$ur) {
        $ur = @$conn->query("SELECT COUNT(*) FROM contact_messages WHERE is_read=0");
      }
      $badge_messages = ($ur && ($row = $ur->fetch_row())) ? (int)$row[0] : 0;
    } else {
      $badge_messages = 0;
    }
  }
  $nav = [
    ['key' => 'dashboard', 'href' => BASE_URL . '/admin', 'icon' => 'layout-dashboard', 'label' => 'Dashboard'],
    ['key' => 'messages', 'href' => BASE_URL . '/admin/messages', 'icon' => 'message-circle', 'label' => 'Messages', 'badge' => (int)($badge_messages ?? 0)],
    ['key' => 'reports', 'href' => BASE_URL . '/admin/reports', 'icon' => 'bar-chart-3', 'label' => 'Reports'],
    ['key' => 'usage', 'href' => BASE_URL . '/admin/usage', 'icon' => 'activity', 'label' => 'Usage'],
    ['key' => 'bookings', 'href' => BASE_URL . '/admin/bookings', 'icon' => 'calendar-check', 'label' => 'Bookings'],
    ['key' => 'applications', 'href' => BASE_URL . '/admin/applications', 'icon' => 'file-text', 'label' => 'Applications'],
    ['key' => 'users', 'href' => BASE_URL . '/admin/users', 'icon' => 'users', 'label' => 'Users'],
    ['key' => 'settings', 'href' => BASE_URL . '/settings', 'icon' => 'settings', 'label' => 'Settings'],
  ];
} elseif ($dash_role === 'agent') {
  $nav = [
    ['key' => 'dashboard', 'href' => BASE_URL . '/agent', 'icon' => 'layout-dashboard', 'label' => 'Dashboard'],
    ['key' => 'reports', 'href' => BASE_URL . '/agent/reports', 'icon' => 'bar-chart-3', 'label' => 'Reports'],
    ['key' => 'bookings', 'href' => BASE_URL . '/agent/bookings', 'icon' => 'calendar-check', 'label' => 'Bookings', 'badge' => (int)($badge_bookings ?? 0)],
    ['key' => 'applications', 'href' => BASE_URL . '/agent/applications', 'icon' => 'file-text', 'label' => 'Applications', 'badge' => (int)($badge_apps ?? 0)],
    ['key' => 'settings', 'href' => BASE_URL . '/settings', 'icon' => 'settings', 'label' => 'Settings'],
  ];
}

$user_block_bottom = ($dash_role === 'provider');
$show_sidebar_user = !in_array($dash_role, ['admin', 'agent'], true);
$nav_ico_keys = ['dashboard','messages','reports','bookings','applications','users','services','team','settings','book','profile','apply','faq'];
$content_class = trim((string)($content_class ?? 'content'));
if ($content_class === '') $content_class = 'content';
?>
<div class="dash-wrap">
  <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>
  <aside class="sidebar" id="sidebar">
    <?php if ($show_sidebar_user && !$user_block_bottom): ?>
    <div class="sidebar-group sidebar-user-card">
      <div class="sidebar-user">
        <div class="user-avatar"><?= htmlspecialchars($initial) ?></div>
        <div class="user-info">
          <strong><?= htmlspecialchars($user_name) ?></strong>
          <?php if ($dash_role !== 'client'): ?>
          <span><?= htmlspecialchars($role_label) ?></span>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>
    <nav class="sidebar-group sidebar-nav" aria-label="Main">
      <?php foreach ($nav as $item): ?>
        <?php if (isset($item['section'])): ?>
          <div class="nav-section-label"><?= htmlspecialchars($item['section']) ?></div>
        <?php else:
          $ico_key = in_array($item['key'], $nav_ico_keys, true) ? $item['key'] : 'default';
        ?>
          <a href="<?= htmlspecialchars($item['href']) ?>" class="nav-item<?= $dash_page === $item['key'] ? ' active' : '' ?>">
            <span class="nav-ico nav-ico-<?= htmlspecialchars($ico_key) ?>" aria-hidden="true">
              <i data-lucide="<?= htmlspecialchars($item['icon']) ?>"></i>
            </span>
            <span class="nav-label"><?= htmlspecialchars($item['label']) ?></span>
            <?php if (!empty($item['badge'])): ?><span class="nav-badge"><?= (int)$item['badge'] ?></span><?php endif; ?>
            <i data-lucide="chevron-right" class="nav-chevron" aria-hidden="true"></i>
          </a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-group sidebar-footer<?= $user_block_bottom ? ' sidebar-footer-user' : '' ?>">
      <?php if ($user_block_bottom): ?>
      <div class="sidebar-user sidebar-user-bottom">
        <div class="user-avatar"><?= htmlspecialchars($initial) ?></div>
        <div class="user-info">
          <strong><?= htmlspecialchars($user_name) ?></strong>
          <span><?= htmlspecialchars($role_label) ?></span>
        </div>
      </div>
      <?php endif; ?>
      <a href="<?= BASE_URL ?>/logout" class="btn-logout" id="dashLogoutBtn">
        <span class="nav-ico" aria-hidden="true"><i data-lucide="log-out"></i></span>
        <span class="nav-label">Sign Out</span>
      </a>
    </div>
  </aside>

  <div class="main">
    <button class="burger dash-menu-btn" type="button" onclick="toggleSidebar()" aria-label="Menu"><span></span><span></span><span></span></button>
    <div class="<?= htmlspecialchars($content_class) ?>">
