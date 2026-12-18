<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

requireRole('admin');

$admin_name = $_SESSION['user_name'];

$has_table = false;
if ($conn instanceof mysqli) {
    $tc = @$conn->query("SHOW TABLES LIKE 'platform_usage'");
    $has_table = $tc && $tc->num_rows > 0;
    if (!$has_table) {
        @$conn->query("
            CREATE TABLE IF NOT EXISTS platform_usage (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                visitor_id CHAR(36) NOT NULL,
                event_type VARCHAR(40) NOT NULL,
                path VARCHAR(255) NOT NULL DEFAULT '',
                referrer VARCHAR(255) DEFAULT NULL,
                meta VARCHAR(255) DEFAULT NULL,
                user_id INT DEFAULT NULL,
                ip_hash CHAR(64) DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_usage_created (created_at),
                KEY idx_usage_event (event_type),
                KEY idx_usage_visitor (visitor_id),
                KEY idx_usage_path (path)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $tc = @$conn->query("SHOW TABLES LIKE 'platform_usage'");
        $has_table = $tc && $tc->num_rows > 0;
    }
}

$views_today = $views_7 = $views_30 = 0;
$visitors_today = $visitors_7 = $visitors_30 = 0;
$chat_opens = $chat_sends = $login_opens = $book_opens = $register_opens = 0;
$top_pages = [];
$top_events = [];
$daily_map = [];

if ($has_table && $conn instanceof mysqli) {
    $views_today = (int)$conn->query("SELECT COUNT(*) FROM platform_usage WHERE event_type='pageview' AND DATE(created_at)=CURDATE()")->fetch_row()[0];
    $views_7 = (int)$conn->query("SELECT COUNT(*) FROM platform_usage WHERE event_type='pageview' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)")->fetch_row()[0];
    $views_30 = (int)$conn->query("SELECT COUNT(*) FROM platform_usage WHERE event_type='pageview' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")->fetch_row()[0];

    $visitors_today = (int)$conn->query("SELECT COUNT(DISTINCT visitor_id) FROM platform_usage WHERE DATE(created_at)=CURDATE()")->fetch_row()[0];
    $visitors_7 = (int)$conn->query("SELECT COUNT(DISTINCT visitor_id) FROM platform_usage WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)")->fetch_row()[0];
    $visitors_30 = (int)$conn->query("SELECT COUNT(DISTINCT visitor_id) FROM platform_usage WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")->fetch_row()[0];

    $chat_opens = (int)$conn->query("SELECT COUNT(*) FROM platform_usage WHERE event_type='chat_open' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")->fetch_row()[0];
    $chat_sends = (int)$conn->query("SELECT COUNT(*) FROM platform_usage WHERE event_type='chat_send' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")->fetch_row()[0];
    $login_opens = (int)$conn->query("SELECT COUNT(*) FROM platform_usage WHERE event_type='login_open' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")->fetch_row()[0];
    $book_opens = (int)$conn->query("SELECT COUNT(*) FROM platform_usage WHERE event_type='book_open' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")->fetch_row()[0];
    $register_opens = (int)$conn->query("SELECT COUNT(*) FROM platform_usage WHERE event_type='register_open' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")->fetch_row()[0];

    $res = $conn->query("
        SELECT path, COUNT(*) AS cnt
        FROM platform_usage
        WHERE event_type='pageview' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY path
        ORDER BY cnt DESC
        LIMIT 8
    ");
    if ($res) $top_pages = $res->fetch_all(MYSQLI_ASSOC);

    $res = $conn->query("
        SELECT event_type, COUNT(*) AS cnt
        FROM platform_usage
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY event_type
        ORDER BY cnt DESC
    ");
    if ($res) $top_events = $res->fetch_all(MYSQLI_ASSOC);

    $res = $conn->query("
        SELECT DATE(created_at) AS d,
               SUM(event_type='pageview') AS views,
               COUNT(DISTINCT visitor_id) AS visitors,
               COUNT(*) AS events
        FROM platform_usage
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
        GROUP BY DATE(created_at)
        ORDER BY d ASC
    ");
    if ($res) {
        foreach ($res->fetch_all(MYSQLI_ASSOC) as $row) {
            $daily_map[$row['d']] = $row;
        }
    }
}

// Continuous 14-day series
$ux_daily = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $row = $daily_map[$d] ?? ['views' => 0, 'visitors' => 0, 'events' => 0];
    $ux_daily[] = [
        'd' => $d,
        'short' => date('j', strtotime($d)),
        'full' => date('D, j M Y', strtotime($d)),
        'views' => (int)$row['views'],
        'visitors' => (int)$row['visitors'],
        'events' => (int)$row['events'],
    ];
}

$ux_views_sum = array_sum(array_column($ux_daily, 'views'));
$ux_vis_sum = array_sum(array_column($ux_daily, 'visitors'));
$ux_views_max = max(array_column($ux_daily, 'views') ?: [0]);
$ux_vis_max = max(array_column($ux_daily, 'visitors') ?: [0]);
$ux_trend_max = max(1, $ux_views_max, $ux_vis_max);
$ux_views_avg = round($ux_views_sum / 14, 1);

// SVG trend (dual series)
$ux_w = 560; $ux_h = 168; $ux_pad_x = 8; $ux_pad_y = 18;
$ux_plot_w = $ux_w - $ux_pad_x * 2;
$ux_plot_h = $ux_h - $ux_pad_y * 2;
$ux_pts_views = [];
$ux_pts_vis = [];
$n = count($ux_daily);
foreach ($ux_daily as $i => $day) {
    $x = $ux_pad_x + ($i / max($n - 1, 1)) * $ux_plot_w;
    $yV = $ux_pad_y + $ux_plot_h - ($day['views'] / $ux_trend_max) * $ux_plot_h;
    $yU = $ux_pad_y + $ux_plot_h - ($day['visitors'] / $ux_trend_max) * $ux_plot_h;
    $ux_pts_views[] = ['x' => round($x, 2), 'y' => round($yV, 2), 'd' => $day];
    $ux_pts_vis[] = ['x' => round($x, 2), 'y' => round($yU, 2), 'd' => $day];
}
$ux_line_views = $ux_line_vis = $ux_area_views = '';
if ($ux_pts_views) {
    $ux_line_views = 'M' . $ux_pts_views[0]['x'] . ',' . $ux_pts_views[0]['y'];
    $ux_line_vis = 'M' . $ux_pts_vis[0]['x'] . ',' . $ux_pts_vis[0]['y'];
    for ($i = 1; $i < $n; $i++) {
        $ux_line_views .= ' L' . $ux_pts_views[$i]['x'] . ',' . $ux_pts_views[$i]['y'];
        $ux_line_vis .= ' L' . $ux_pts_vis[$i]['x'] . ',' . $ux_pts_vis[$i]['y'];
    }
    $ux_area_views = $ux_line_views
        . ' L' . $ux_pts_views[$n - 1]['x'] . ',' . ($ux_pad_y + $ux_plot_h)
        . ' L' . $ux_pts_views[0]['x'] . ',' . ($ux_pad_y + $ux_plot_h) . ' Z';
}

// Event mix ring
$event_colors = [
    'pageview' => '#007aff',
    'chat_open' => '#5856d6',
    'chat_send' => '#af52de',
    'chat_faq' => '#5ac8fa',
    'login_open' => '#ff9500',
    'register_open' => '#ff2d55',
    'book_open' => '#34c759',
    'cta_click' => '#30b0c7',
    'apply_click' => '#64d2ff',
    'find_worker' => '#ffcc00',
    'contact_submit' => '#8e8e93',
];
$event_labels = [
    'pageview' => 'Pageviews',
    'chat_open' => 'Chat opens',
    'chat_send' => 'Chat sends',
    'chat_faq' => 'Chat FAQs',
    'login_open' => 'Login opens',
    'register_open' => 'Register opens',
    'book_open' => 'Book opens',
    'cta_click' => 'CTA clicks',
    'apply_click' => 'Apply clicks',
    'find_worker' => 'Find worker',
    'contact_submit' => 'Contact',
];
$event_total = array_sum(array_map(fn($r) => (int)$r['cnt'], $top_events)) ?: 0;
$ux_ring_r = 54; $ux_ring_cx = 70; $ux_ring_cy = 70; $ux_ring_stroke = 16;
$ux_ring_circ = 2 * M_PI * $ux_ring_r;
$ux_ring_offset = 0;
$ux_ring_arcs = [];
foreach ($top_events as $ev) {
    $key = $ev['event_type'];
    $count = (int)$ev['cnt'];
    $frac = $event_total > 0 ? $count / $event_total : 0;
    $len = $frac * $ux_ring_circ;
    $ux_ring_arcs[] = [
        'key' => $key,
        'label' => $event_labels[$key] ?? ucwords(str_replace('_', ' ', $key)),
        'color' => $event_colors[$key] ?? '#8e8e93',
        'count' => $count,
        'pct' => round($frac * 100),
        'dash' => round($len, 2) . ' ' . round($ux_ring_circ - $len, 2),
        'offset' => round(-$ux_ring_offset, 2),
    ];
    $ux_ring_offset += $len;
}

$page_max = 1;
foreach ($top_pages as $p) $page_max = max($page_max, (int)$p['cnt']);

// Action metrics for bar chart
$action_metrics = [
    ['label' => 'Chat opens', 'cnt' => $chat_opens, 'icon' => 'message-circle', 'tone' => 'tone-0'],
    ['label' => 'Chat sends', 'cnt' => $chat_sends, 'icon' => 'send', 'tone' => 'tone-1'],
    ['label' => 'Login opens', 'cnt' => $login_opens, 'icon' => 'log-in', 'tone' => 'tone-2'],
    ['label' => 'Register opens', 'cnt' => $register_opens, 'icon' => 'user-plus', 'tone' => 'tone-3'],
    ['label' => 'Book opens', 'cnt' => $book_opens, 'icon' => 'clipboard-list', 'tone' => 'tone-0'],
];
$action_max = max(1, max(array_column($action_metrics, 'cnt') ?: [1]));

$page_title   = 'Usage';
$page_heading = 'Platform Usage';
$page_sub     = 'Analytics from consented visitors';
$dash_role    = 'admin';
$dash_page    = 'usage';
$user_name    = $admin_name;
include __DIR__ . '/../includes/dash-head.php';
?>
</head>
<body>
<?php include __DIR__ . '/../includes/dash-sidebar.php'; ?>

<section class="ba-analytics ba-apple" id="usageAnalytics" aria-label="Usage analytics">
  <div class="ba-head">
    <div>
      <h2 class="ba-title">Usage Trends</h2>
      <p class="ba-sub">First-party metrics from visitors who allowed analytics cookies.</p>
    </div>
  </div>

  <div class="ba-kpis ba-kpis-apple" style="grid-template-columns:repeat(4,minmax(0,1fr))">
    <article class="ba-kpi tone-blue">
      <div class="ba-kpi-top"><span class="ba-kpi-label">Visitors today</span><i data-lucide="users"></i></div>
      <div class="ba-kpi-num"><?= (int)$visitors_today ?></div>
      <div class="ba-kpi-detail"><span><?= (int)$views_today ?> pageviews</span></div>
    </article>
    <article class="ba-kpi tone-teal">
      <div class="ba-kpi-top"><span class="ba-kpi-label">Last 7 days</span><i data-lucide="calendar"></i></div>
      <div class="ba-kpi-num"><?= (int)$visitors_7 ?></div>
      <div class="ba-kpi-detail"><span><?= (int)$views_7 ?> pageviews</span></div>
    </article>
    <article class="ba-kpi tone-green">
      <div class="ba-kpi-top"><span class="ba-kpi-label">Last 30 days</span><i data-lucide="activity"></i></div>
      <div class="ba-kpi-num"><?= (int)$visitors_30 ?></div>
      <div class="ba-kpi-detail"><span><?= (int)$views_30 ?> pageviews</span></div>
    </article>
    <article class="ba-kpi tone-pink">
      <div class="ba-kpi-top"><span class="ba-kpi-label">Chat (30d)</span><i data-lucide="message-circle"></i></div>
      <div class="ba-kpi-num"><?= (int)$chat_opens ?></div>
      <div class="ba-kpi-detail"><span><?= (int)$chat_sends ?> sends</span></div>
    </article>
  </div>

  <div class="ba-grid">
    <article class="ba-card ba-card-wide">
      <header class="ba-card-head">
        <div>
          <h3>Daily volume</h3>
          <p>Hover a point for visitors and pageviews</p>
        </div>
        <div class="ba-legend">
          <span><i class="ba-dot" style="background:#007aff"></i> Visitors</span>
          <span><i class="ba-dot" style="background:#34c759"></i> Pageviews</span>
        </div>
      </header>
      <div class="ba-trend" id="uxTrend">
        <svg viewBox="0 0 <?= $ux_w ?> <?= $ux_h ?>" preserveAspectRatio="none" class="ba-trend-svg" aria-hidden="true">
          <defs>
            <linearGradient id="uxTrendFill" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#34c759" stop-opacity=".22"/>
              <stop offset="100%" stop-color="#34c759" stop-opacity="0"/>
            </linearGradient>
          </defs>
          <?php for ($g = 0; $g <= 3; $g++):
            $gy = $ux_pad_y + ($ux_plot_h * $g / 3);
          ?>
            <line class="ba-gridline" x1="<?= $ux_pad_x ?>" y1="<?= $gy ?>" x2="<?= $ux_w - $ux_pad_x ?>" y2="<?= $gy ?>"/>
          <?php endfor; ?>
          <?php if ($ux_area_views): ?>
            <path d="<?= e($ux_area_views) ?>" fill="url(#uxTrendFill)"/>
            <path d="<?= e($ux_line_views) ?>" fill="none" stroke="#34c759" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
            <path d="<?= e($ux_line_vis) ?>" fill="none" stroke="#007aff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
          <?php endif; ?>
          <?php foreach ($ux_pts_vis as $i => $pt): ?>
            <circle class="ba-trend-point ux-trend-point" cx="<?= $pt['x'] ?>" cy="<?= $pt['y'] ?>" r="4.5"
              data-full="<?= e($pt['d']['full']) ?>"
              data-visitors="<?= (int)$pt['d']['visitors'] ?>"
              data-views="<?= (int)$pt['d']['views'] ?>"
              data-events="<?= (int)$pt['d']['events'] ?>"/>
          <?php endforeach; ?>
        </svg>
        <div class="ba-trend-labels">
          <?php foreach ($ux_daily as $i => $day): ?>
            <span class="<?= $i % 2 === 0 ? '' : 'ba-hide-sm' ?>"><?= e($day['short']) ?></span>
          <?php endforeach; ?>
        </div>
        <div class="ba-tooltip" id="uxTrendTip" hidden></div>
      </div>
      <footer class="ba-card-foot">
        <div><strong><?= (int)$ux_views_sum ?></strong><span>14-day pageviews</span></div>
        <div><strong><?= e((string)$ux_views_avg) ?></strong><span>Daily avg views</span></div>
        <div><strong><?= (int)$ux_vis_sum ?></strong><span>Visitor-days</span></div>
        <div><strong><?= (int)$ux_views_max ?></strong><span>Peak day views</span></div>
      </footer>
    </article>

    <article class="ba-card ux-card">
      <header class="ba-card-head">
        <div>
          <h3>Event mix</h3>
          <p>Share of tracked events, last 30 days</p>
        </div>
      </header>
      <div class="ux-mix">
        <div class="ux-mix-ring">
          <svg viewBox="0 0 140 140" class="ba-ring" aria-hidden="true">
            <circle cx="<?= $ux_ring_cx ?>" cy="<?= $ux_ring_cy ?>" r="<?= $ux_ring_r ?>"
              fill="none" stroke="rgba(118,118,128,.14)" stroke-width="<?= $ux_ring_stroke ?>" stroke-linecap="round"/>
            <?php foreach ($ux_ring_arcs as $arc): ?>
              <circle class="ba-ring-seg" cx="<?= $ux_ring_cx ?>" cy="<?= $ux_ring_cy ?>" r="<?= $ux_ring_r ?>"
                fill="none" stroke="<?= e($arc['color']) ?>" stroke-width="<?= $ux_ring_stroke ?>"
                stroke-dasharray="<?= e($arc['dash']) ?>" stroke-dashoffset="<?= e((string)$arc['offset']) ?>"
                stroke-linecap="round" transform="rotate(-90 <?= $ux_ring_cx ?> <?= $ux_ring_cy ?>)"/>
            <?php endforeach; ?>
            <text x="<?= $ux_ring_cx ?>" y="<?= $ux_ring_cy - 2 ?>" text-anchor="middle" class="ba-ring-total"><?= (int)$event_total ?></text>
            <text x="<?= $ux_ring_cx ?>" y="<?= $ux_ring_cy + 16 ?>" text-anchor="middle" class="ba-ring-caption">Events</text>
          </svg>
        </div>
        <div class="ux-inset" role="list">
          <?php if (!$ux_ring_arcs): ?>
            <div class="ux-inset-empty">No events yet</div>
          <?php else: foreach (array_slice($ux_ring_arcs, 0, 6) as $arc): ?>
            <div class="ux-inset-row" role="listitem">
              <span class="ux-swatch" style="background:<?= e($arc['color']) ?>"></span>
              <div class="ux-inset-copy">
                <strong><?= e($arc['label']) ?></strong>
                <span><?= (int)$arc['count'] ?> events</span>
              </div>
              <em class="ux-inset-pct"><?= (int)$arc['pct'] ?>%</em>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </article>

    <article class="ba-card ux-card">
      <header class="ba-card-head">
        <div>
          <h3>Key actions</h3>
          <p>Engagement metrics, last 30 days</p>
        </div>
      </header>
      <div class="ux-actions">
        <?php
          $action_colors = [
            'tone-0' => '#007aff',
            'tone-1' => '#34c759',
            'tone-2' => '#ff9500',
            'tone-3' => '#af52de',
          ];
          foreach ($action_metrics as $m):
            $pct = $action_max > 0 ? round(($m['cnt'] / $action_max) * 100) : 0;
            $color = $action_colors[$m['tone']] ?? '#007aff';
        ?>
          <div class="ux-action">
            <div class="ux-action-top">
              <span class="ux-action-ico" style="background:<?= e($color) ?>">
                <i data-lucide="<?= e($m['icon']) ?>"></i>
              </span>
              <div class="ux-action-meta">
                <span class="ux-action-label"><?= e($m['label']) ?></span>
                <strong class="ux-action-num" style="color:<?= e($color) ?>"><?= (int)$m['cnt'] ?></strong>
              </div>
            </div>
            <div class="ux-action-track">
              <div class="ux-action-fill" style="width:<?= max(4, $pct) ?>%;background:<?= e($color) ?>"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </article>

    <article class="ba-card ba-card-wide ux-card">
      <header class="ba-card-head">
        <div>
          <h3>Top pages</h3>
          <p>Most viewed paths, last 30 days</p>
        </div>
      </header>
      <div class="ux-pages" role="list">
        <?php if (!$top_pages): ?>
          <div class="ux-inset-empty">No pageviews yet. Stats appear after visitors allow analytics.</div>
        <?php else: foreach ($top_pages as $i => $p):
          $pct = $page_max > 0 ? round(((int)$p['cnt'] / $page_max) * 100) : 0;
          $share = $views_30 > 0 ? round(((int)$p['cnt'] / $views_30) * 100) : 0;
          $path = $p['path'] !== '' ? $p['path'] : '/';
        ?>
          <div class="ux-page" role="listitem">
            <span class="ux-page-rank"><?= $i + 1 ?></span>
            <div class="ux-page-body">
              <div class="ux-page-top">
                <strong><?= e($path) ?></strong>
                <span class="ux-page-stats">
                  <b><?= (int)$p['cnt'] ?></b>
                  <small><?= $share ?>%</small>
                </span>
              </div>
              <div class="ux-page-track">
                <div class="ux-page-fill" style="width:<?= max(4, $pct) ?>%"></div>
              </div>
            </div>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </article>
  </div>
</section>

<script>
(function(){
  var tip = document.getElementById('uxTrendTip');
  var trend = document.getElementById('uxTrend');
  if (!tip || !trend) return;
  trend.querySelectorAll('.ux-trend-point').forEach(function(pt){
    pt.addEventListener('mouseenter', function(){
      tip.hidden = false;
      tip.innerHTML =
        '<strong>' + pt.dataset.full + '</strong>' +
        '<span>Visitors <b>' + pt.dataset.visitors + '</b></span>' +
        '<span>Pageviews <b>' + pt.dataset.views + '</b></span>' +
        '<span>Events <b>' + pt.dataset.events + '</b></span>';
      var svg = trend.querySelector('svg');
      var box = trend.getBoundingClientRect();
      var svgBox = svg.getBoundingClientRect();
      var cx = parseFloat(pt.getAttribute('cx'));
      var cy = parseFloat(pt.getAttribute('cy'));
      var x = ((cx / 560) * svgBox.width) - 70;
      var y = ((cy / 168) * svgBox.height) - 78;
      tip.style.left = Math.min(box.width - 168, Math.max(6, x)) + 'px';
      tip.style.top = Math.max(4, y) + 'px';
      trend.querySelectorAll('.ux-trend-point').forEach(function(p){ p.classList.remove('is-active'); });
      pt.classList.add('is-active');
    });
    pt.addEventListener('mouseleave', function(){
      tip.hidden = true;
      pt.classList.remove('is-active');
    });
  });
})();
</script>
<?php include __DIR__ . '/../includes/dash-end.php'; ?>
