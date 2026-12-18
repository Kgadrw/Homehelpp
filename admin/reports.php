<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

requireRole('admin');

$admin_name = $_SESSION['user_name'];

// ── PLATFORM SNAPSHOT ─────────────────────────────────────────
$total_users     = (int)$conn->query("SELECT COUNT(*) FROM users WHERE role != 'admin'")->fetch_row()[0];
$total_clients   = (int)$conn->query("SELECT COUNT(*) FROM users WHERE role='client'")->fetch_row()[0];
$total_providers = (int)$conn->query("SELECT COUNT(*) FROM users WHERE role='provider'")->fetch_row()[0];
$total_agents    = (int)$conn->query("SELECT COUNT(*) FROM users WHERE role='agent'")->fetch_row()[0];
$total_apps      = (int)$conn->query("SELECT COUNT(*) FROM job_applications")->fetch_row()[0];
$approved_apps   = (int)$conn->query("SELECT COUNT(*) FROM job_applications WHERE status='approved'")->fetch_row()[0];

// ── BOOKING ANALYTICS ─────────────────────────────────────────
$cnt_stmt = $conn->query("SELECT status, COUNT(*) as cnt FROM bookings GROUP BY status");
$counts = ['all' => 0];
foreach ($cnt_stmt->fetch_all(MYSQLI_ASSOC) as $r) {
    $counts[$r['status']] = (int)$r['cnt'];
    $counts['all'] += (int)$r['cnt'];
}

$ax_total      = (int)($counts['all'] ?? 0);
$ax_pending    = (int)($counts['pending'] ?? 0);
$ax_review     = (int)($counts['under_review'] ?? 0);
$ax_completed  = (int)($counts['completed'] ?? 0);
$ax_hold       = (int)($counts['hold'] ?? 0);
$ax_approved   = (int)($counts['approved'] ?? 0);
$ax_rejected   = (int)($counts['rejected'] ?? 0);
$ax_cancelled  = (int)($counts['cancelled'] ?? 0);
$ax_actionable = $ax_pending + $ax_review;
$ax_won        = $ax_completed + $ax_approved;
$ax_closed     = $ax_won + $ax_rejected + $ax_cancelled + $ax_hold;
$ax_win_rate   = $ax_closed > 0 ? round(($ax_won / $ax_closed) * 100) : 0;

$ax_this_month = (int)$conn->query("SELECT COUNT(*) FROM bookings WHERE YEAR(created_at)=YEAR(CURDATE()) AND MONTH(created_at)=MONTH(CURDATE())")->fetch_row()[0];
$ax_last_month = (int)$conn->query("SELECT COUNT(*) FROM bookings WHERE YEAR(created_at)=YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND MONTH(created_at)=MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))")->fetch_row()[0];
$ax_mom        = $ax_last_month > 0 ? round((($ax_this_month - $ax_last_month) / $ax_last_month) * 100) : ($ax_this_month > 0 ? 100 : 0);

$ax_this_week  = (int)$conn->query("SELECT COUNT(*) FROM bookings WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)")->fetch_row()[0];
$ax_today      = (int)$conn->query("SELECT COUNT(*) FROM bookings WHERE DATE(created_at)=CURDATE()")->fetch_row()[0];

$ax_money = $conn->query("
    SELECT
      COALESCE(SUM(calculated_price),0) AS pipeline,
      COALESCE(SUM(CASE WHEN status IN ('completed','approved') THEN calculated_price ELSE 0 END),0) AS won_value,
      COALESCE(AVG(NULLIF(calculated_price,0)),0) AS avg_value
    FROM bookings
")->fetch_assoc();
$ax_pipeline = (float)($ax_money['pipeline'] ?? 0);
$ax_won_val  = (float)($ax_money['won_value'] ?? 0);
$ax_avg_val  = (float)($ax_money['avg_value'] ?? 0);

$ax_unassigned = (int)$conn->query("SELECT COUNT(*) FROM bookings WHERE agent_id IS NULL AND status IN ('pending','under_review','approved')")->fetch_row()[0];

$ax_daily_raw = $conn->query("
    SELECT DATE(created_at) AS d, COUNT(*) AS total,
           SUM(status IN ('completed','approved')) AS won,
           SUM(status='pending') AS pending,
           COALESCE(SUM(calculated_price),0) AS value
    FROM bookings
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
    GROUP BY DATE(created_at)
    ORDER BY d ASC
")->fetch_all(MYSQLI_ASSOC);
$ax_daily_map = [];
foreach ($ax_daily_raw as $row) $ax_daily_map[$row['d']] = $row;
$ax_daily = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $row = $ax_daily_map[$d] ?? null;
    $ax_daily[] = [
        'date'    => $d,
        'short'   => date('j', strtotime($d)),
        'full'    => date('D, j M Y', strtotime($d)),
        'total'   => $row ? (int)$row['total'] : 0,
        'won'     => $row ? (int)$row['won'] : 0,
        'pending' => $row ? (int)$row['pending'] : 0,
        'value'   => $row ? (float)$row['value'] : 0,
    ];
}
$ax_daily_max = max(array_column($ax_daily, 'total') ?: [1]);
$ax_daily_sum = array_sum(array_column($ax_daily, 'total'));
$ax_daily_avg = $ax_daily_sum > 0 ? round($ax_daily_sum / 14, 1) : 0;

$ax_monthly_raw = $conn->query("
    SELECT DATE_FORMAT(created_at,'%Y-%m') AS mk,
           COUNT(*) AS total,
           SUM(status IN ('completed','approved')) AS won,
           SUM(status IN ('pending','under_review')) AS open_cnt,
           COALESCE(SUM(calculated_price),0) AS value
    FROM bookings
    WHERE created_at >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
    GROUP BY mk
    ORDER BY mk ASC
")->fetch_all(MYSQLI_ASSOC);
$ax_month_map = [];
foreach ($ax_monthly_raw as $row) $ax_month_map[$row['mk']] = $row;
$ax_monthly = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime(date('Y-m-01') . " -$i months");
    $mk = date('Y-m', $ts);
    $row = $ax_month_map[$mk] ?? null;
    $ax_monthly[] = [
        'key'   => $mk,
        'label' => date('M', $ts),
        'full'  => date('F Y', $ts),
        'total' => $row ? (int)$row['total'] : 0,
        'won'   => $row ? (int)$row['won'] : 0,
        'open'  => $row ? (int)$row['open_cnt'] : 0,
        'value' => $row ? (float)$row['value'] : 0,
    ];
}
$ax_month_max = max(array_column($ax_monthly, 'total') ?: [1]);

$ax_status_parts = [
    ['key'=>'pending',      'label'=>'Pending',      'count'=>$ax_pending,   'color'=>'#ff9500'],
    ['key'=>'under_review', 'label'=>'Under Review', 'count'=>$ax_review,    'color'=>'#007aff'],
    ['key'=>'completed',    'label'=>'Completed',    'count'=>$ax_completed, 'color'=>'#34c759'],
    ['key'=>'approved',     'label'=>'Approved',     'count'=>$ax_approved,  'color'=>'#30d158'],
    ['key'=>'hold',         'label'=>'On Hold',      'count'=>$ax_hold,      'color'=>'#af52de'],
    ['key'=>'rejected',     'label'=>'Rejected',     'count'=>$ax_rejected,  'color'=>'#ff3b30'],
    ['key'=>'cancelled',    'label'=>'Cancelled',    'count'=>$ax_cancelled, 'color'=>'#8e8e93'],
];
$ax_status_parts = array_values(array_filter($ax_status_parts, fn($p) => $p['count'] > 0));

$ax_places = $conn->query("
    SELECT COALESCE(NULLIF(TRIM(neighbourhood),''), NULLIF(TRIM(location),''), 'Unknown') AS place,
           COUNT(*) AS total,
           SUM(status IN ('completed','approved')) AS won,
           COALESCE(SUM(calculated_price),0) AS value
    FROM bookings
    GROUP BY place
    ORDER BY total DESC
    LIMIT 8
")->fetch_all(MYSQLI_ASSOC);
$ax_place_max = max(array_column($ax_places, 'total') ?: [1]);

$ax_wd_raw = $conn->query("
    SELECT DAYOFWEEK(created_at) AS dow, COUNT(*) AS total
    FROM bookings
    GROUP BY dow
")->fetch_all(MYSQLI_ASSOC);
$ax_wd_map = [];
foreach ($ax_wd_raw as $r) $ax_wd_map[(int)$r['dow']] = (int)$r['total'];
$ax_weekdays = [];
$wd_names = [2=>'Mon',3=>'Tue',4=>'Wed',5=>'Thu',6=>'Fri',7=>'Sat',1=>'Sun'];
foreach ([2,3,4,5,6,7,1] as $dow) {
    $ax_weekdays[] = ['label'=>$wd_names[$dow], 'total'=>$ax_wd_map[$dow] ?? 0];
}
$ax_wd_max = max(array_column($ax_weekdays, 'total') ?: [1]);
$ax_peak_day = '—';
$ax_peak_cnt = 0;
foreach ($ax_weekdays as $wd) {
    if ($wd['total'] > $ax_peak_cnt) { $ax_peak_cnt = $wd['total']; $ax_peak_day = $wd['label']; }
}

$top_agents = $conn->query("
    SELECT u.name,
           COUNT(b.id) AS total,
           SUM(b.status='completed') AS completed,
           SUM(b.status='pending')   AS pending
    FROM users u
    LEFT JOIN bookings b ON b.agent_id = u.id
    WHERE u.role = 'agent'
    GROUP BY u.id, u.name
    ORDER BY total DESC
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

$fmt_rwf = function($n) {
    $n = (float)$n;
    if ($n >= 1000000) return number_format($n / 1000000, 1) . 'M';
    if ($n >= 1000) return number_format($n / 1000, 1) . 'K';
    return number_format($n, 0);
};

$ax_trend_w = 560; $ax_trend_h = 168; $ax_pad_x = 8; $ax_pad_y = 18;
$ax_plot_w = $ax_trend_w - $ax_pad_x * 2;
$ax_plot_h = $ax_trend_h - $ax_pad_y * 2;
$ax_pts = [];
foreach ($ax_daily as $i => $day) {
    $x = $ax_pad_x + ($i / max(count($ax_daily) - 1, 1)) * $ax_plot_w;
    $y = $ax_pad_y + $ax_plot_h - ($ax_daily_max > 0 ? ($day['total'] / $ax_daily_max) * $ax_plot_h : 0);
    $ax_pts[] = ['x'=>round($x,2),'y'=>round($y,2),'d'=>$day];
}
$ax_line = '';
$ax_area = '';
if ($ax_pts) {
    $ax_line = 'M' . $ax_pts[0]['x'] . ',' . $ax_pts[0]['y'];
    for ($i = 1; $i < count($ax_pts); $i++) $ax_line .= ' L' . $ax_pts[$i]['x'] . ',' . $ax_pts[$i]['y'];
    $ax_area = $ax_line . ' L' . $ax_pts[count($ax_pts)-1]['x'] . ',' . ($ax_pad_y + $ax_plot_h)
             . ' L' . $ax_pts[0]['x'] . ',' . ($ax_pad_y + $ax_plot_h) . ' Z';
}
$ax_ring_r = 54; $ax_ring_cx = 70; $ax_ring_cy = 70; $ax_ring_stroke = 16;
$ax_ring_circ = 2 * M_PI * $ax_ring_r;
$ax_ring_offset = 0;
$ax_ring_arcs = [];
foreach ($ax_status_parts as $part) {
    $frac = $ax_total > 0 ? $part['count'] / $ax_total : 0;
    $len = $frac * $ax_ring_circ;
    $ax_ring_arcs[] = array_merge($part, [
        'dash' => round($len, 2) . ' ' . round($ax_ring_circ - $len, 2),
        'offset' => round(-$ax_ring_offset, 2),
        'pct' => round($frac * 100),
    ]);
    $ax_ring_offset += $len;
}

$bookings_base = BASE_URL . '/admin/bookings';

$page_title   = 'Reports';
$page_heading = 'Reports';
$dash_role    = 'admin';
$dash_page    = 'reports';
$user_name    = $admin_name;
include __DIR__ . '/../includes/dash-head.php';
?>
</head>
<body>
<?php include __DIR__ . '/../includes/dash-sidebar.php'; ?>

<div class="rp-page">
  <header class="rp-hero">
    <h1 class="rp-title">Summary</h1>
  </header>

  <div class="ba-kpis ba-kpis-apple">
    <article class="ba-kpi tone-blue">
      <div class="ba-kpi-top"><span class="ba-kpi-label">Total</span><i data-lucide="layers"></i></div>
      <div class="ba-kpi-num"><?= (int)$ax_total ?></div>
      <div class="ba-kpi-detail">
        <span><?= (int)$ax_today ?> today</span>
        <span><?= (int)$ax_this_week ?> this week</span>
      </div>
    </article>
    <article class="ba-kpi tone-indigo">
      <div class="ba-kpi-top"><span class="ba-kpi-label">This Month</span><i data-lucide="calendar"></i></div>
      <div class="ba-kpi-num"><?= (int)$ax_this_month ?></div>
      <div class="ba-kpi-detail">
        <span class="ba-delta <?= $ax_mom >= 0 ? 'up' : 'down' ?>">
          <?= $ax_mom >= 0 ? '↑' : '↓' ?> <?= abs((int)$ax_mom) ?>%
        </span>
        <span>vs <?= (int)$ax_last_month ?> last month</span>
      </div>
    </article>
    <article class="ba-kpi tone-orange">
      <div class="ba-kpi-top"><span class="ba-kpi-label">Needs Action</span><i data-lucide="inbox"></i></div>
      <div class="ba-kpi-num"><?= (int)$ax_actionable ?></div>
      <div class="ba-kpi-detail">
        <span><?= (int)$ax_pending ?> pending</span>
        <span><?= (int)$ax_review ?> review</span>
      </div>
    </article>
    <article class="ba-kpi tone-green">
      <div class="ba-kpi-top"><span class="ba-kpi-label">Win Rate</span><i data-lucide="trophy"></i></div>
      <div class="ba-kpi-num"><?= (int)$ax_win_rate ?><small>%</small></div>
      <div class="ba-kpi-detail">
        <span><?= (int)$ax_won ?> won</span>
        <span><?= (int)$ax_closed ?> closed</span>
      </div>
    </article>
    <article class="ba-kpi tone-teal">
      <div class="ba-kpi-top"><span class="ba-kpi-label">Pipeline</span><i data-lucide="wallet"></i></div>
      <div class="ba-kpi-num"><?= e($fmt_rwf($ax_pipeline)) ?></div>
      <div class="ba-kpi-detail">
        <span>Won <?= e($fmt_rwf($ax_won_val)) ?></span>
        <span>Avg <?= e($fmt_rwf($ax_avg_val)) ?></span>
      </div>
    </article>
    <article class="ba-kpi tone-pink">
      <div class="ba-kpi-top"><span class="ba-kpi-label">Unassigned</span><i data-lucide="user-round-x"></i></div>
      <div class="ba-kpi-num"><?= (int)$ax_unassigned ?></div>
      <div class="ba-kpi-detail">
        <span>Open bookings</span>
        <span>Peak <?= e($ax_peak_day) ?></span>
      </div>
    </article>
  </div>

  <p class="rp-section-label">Platform</p>
  <div class="rp-group">
    <div class="rp-row">
      <span class="rp-row-icon blue"><i data-lucide="users"></i></span>
      <div class="rp-row-body">
        <strong>Users</strong>
        <span><?= $total_clients ?> clients · <?= $total_providers ?> seekers · <?= $total_agents ?> team</span>
      </div>
      <em class="rp-row-value"><?= $total_users ?></em>
    </div>
    <div class="rp-row">
      <span class="rp-row-icon orange"><i data-lucide="briefcase"></i></span>
      <div class="rp-row-body">
        <strong>Applications</strong>
        <span><?= $approved_apps ?> approved</span>
      </div>
      <em class="rp-row-value"><?= $total_apps ?></em>
    </div>
    <a class="rp-row" href="<?= e($bookings_base) ?>">
      <span class="rp-row-icon green"><i data-lucide="calendar-check"></i></span>
      <div class="rp-row-body">
        <strong>Bookings desk</strong>
        <span><?= $ax_actionable ?> need action</span>
      </div>
      <em class="rp-row-value"><?= $ax_total ?></em>
      <i data-lucide="chevron-right" class="rp-chevron"></i>
    </a>
  </div>

<section class="ba-analytics ba-apple" id="bookingAnalytics" aria-label="Booking analytics">
  <div class="ba-head">
    <div>
      <h2 class="ba-title">Booking Trends</h2>
    </div>
  </div>

  <div class="ba-grid">
    <article class="ba-card ba-card-wide">
      <header class="ba-card-head">
        <div>
          <h3>Daily Volume</h3>
          <p>Hover a point for total, won, pending and value</p>
        </div>
        <div class="ba-legend">
          <span><i class="ba-dot" style="background:#007aff"></i> Total</span>
          <span><i class="ba-dot" style="background:#34c759"></i> Won</span>
        </div>
      </header>
      <div class="ba-trend" id="baTrend">
        <svg viewBox="0 0 <?= $ax_trend_w ?> <?= $ax_trend_h ?>" preserveAspectRatio="none" class="ba-trend-svg" aria-hidden="true">
          <defs>
            <linearGradient id="baTrendFill" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#007aff" stop-opacity=".28"/>
              <stop offset="100%" stop-color="#007aff" stop-opacity="0"/>
            </linearGradient>
          </defs>
          <?php for ($g = 0; $g <= 3; $g++):
            $gy = $ax_pad_y + ($ax_plot_h * $g / 3);
          ?>
            <line class="ba-gridline" x1="<?= $ax_pad_x ?>" y1="<?= $gy ?>" x2="<?= $ax_trend_w - $ax_pad_x ?>" y2="<?= $gy ?>"/>
          <?php endfor; ?>
          <?php if ($ax_area): ?>
            <path d="<?= e($ax_area) ?>" fill="url(#baTrendFill)"/>
            <path d="<?= e($ax_line) ?>" class="ba-trend-line" fill="none"/>
          <?php endif; ?>
          <?php foreach ($ax_pts as $i => $pt): ?>
            <circle class="ba-trend-point" cx="<?= $pt['x'] ?>" cy="<?= $pt['y'] ?>" r="4.5"
              data-full="<?= e($pt['d']['full']) ?>"
              data-total="<?= (int)$pt['d']['total'] ?>"
              data-won="<?= (int)$pt['d']['won'] ?>"
              data-pending="<?= (int)$pt['d']['pending'] ?>"
              data-value="<?= e(number_format($pt['d']['value'], 0)) ?>"/>
          <?php endforeach; ?>
        </svg>
        <div class="ba-trend-labels">
          <?php foreach ($ax_daily as $i => $day): ?>
            <span class="<?= $i % 2 === 0 ? '' : 'ba-hide-sm' ?>"><?= e($day['short']) ?></span>
          <?php endforeach; ?>
        </div>
        <div class="ba-tooltip" id="baTrendTip" hidden></div>
      </div>
      <footer class="ba-card-foot">
        <div><strong><?= (int)$ax_daily_sum ?></strong><span>14-day total</span></div>
        <div><strong><?= e((string)$ax_daily_avg) ?></strong><span>Daily average</span></div>
        <div><strong><?= (int)$ax_daily_max ?></strong><span>Peak day volume</span></div>
        <div><strong><?= e($fmt_rwf(array_sum(array_column($ax_daily,'value')))) ?></strong><span>14-day value (RWF)</span></div>
      </footer>
    </article>

    <article class="ba-card">
      <header class="ba-card-head">
        <div>
          <h3>Status</h3>
          <p>Share of every booking</p>
        </div>
      </header>
      <div class="ba-ring-wrap">
        <svg viewBox="0 0 140 140" class="ba-ring" aria-hidden="true">
          <circle cx="<?= $ax_ring_cx ?>" cy="<?= $ax_ring_cy ?>" r="<?= $ax_ring_r ?>"
            fill="none" stroke="rgba(118,118,128,.16)" stroke-width="<?= $ax_ring_stroke ?>"/>
          <?php foreach ($ax_ring_arcs as $arc): ?>
            <circle class="ba-ring-seg" cx="<?= $ax_ring_cx ?>" cy="<?= $ax_ring_cy ?>" r="<?= $ax_ring_r ?>"
              fill="none" stroke="<?= e($arc['color']) ?>" stroke-width="<?= $ax_ring_stroke ?>"
              stroke-dasharray="<?= e($arc['dash']) ?>" stroke-dashoffset="<?= e((string)$arc['offset']) ?>"
              stroke-linecap="butt" transform="rotate(-90 <?= $ax_ring_cx ?> <?= $ax_ring_cy ?>)"/>
          <?php endforeach; ?>
          <text x="<?= $ax_ring_cx ?>" y="<?= $ax_ring_cy - 4 ?>" text-anchor="middle" class="ba-ring-total"><?= (int)$ax_total ?></text>
          <text x="<?= $ax_ring_cx ?>" y="<?= $ax_ring_cy + 14 ?>" text-anchor="middle" class="ba-ring-caption">bookings</text>
        </svg>
        <ul class="ba-ring-legend">
          <?php foreach ($ax_ring_arcs as $arc): ?>
            <li>
              <span class="ba-swatch" style="background:<?= e($arc['color']) ?>"></span>
              <div class="ba-ring-meta">
                <strong><?= e($arc['label']) ?></strong>
                <span><?= (int)$arc['count'] ?> · <?= (int)$arc['pct'] ?>%</span>
              </div>
              <a class="ba-ring-link" href="<?= e($bookings_base) ?>?status=<?= e($arc['key']) ?>">View</a>
            </li>
          <?php endforeach; ?>
          <?php if (!$ax_ring_arcs): ?>
            <li class="ba-empty-li">No status data yet</li>
          <?php endif; ?>
        </ul>
      </div>
    </article>

    <article class="ba-card">
      <header class="ba-card-head">
        <div>
          <h3>Monthly</h3>
          <p>Last 6 months</p>
        </div>
      </header>
      <div class="ba-months" id="baMonths">
        <?php foreach ($ax_monthly as $m):
          $h = $ax_month_max > 0 ? max(6, round(($m['total'] / $ax_month_max) * 100)) : 6;
          $hw = $ax_month_max > 0 && $m['total'] > 0 ? max(4, round(($m['won'] / $ax_month_max) * 100)) : 0;
        ?>
          <button type="button" class="ba-month"
            data-full="<?= e($m['full']) ?>"
            data-total="<?= (int)$m['total'] ?>"
            data-won="<?= (int)$m['won'] ?>"
            data-open="<?= (int)$m['open'] ?>"
            data-value="<?= e(number_format($m['value'], 0)) ?>">
            <div class="ba-month-bars">
              <span class="ba-month-bar total" style="height:<?= $h ?>%"></span>
              <span class="ba-month-bar won" style="height:<?= $hw ?>%"></span>
            </div>
            <strong><?= (int)$m['total'] ?></strong>
            <span><?= e($m['label']) ?></span>
          </button>
        <?php endforeach; ?>
      </div>
      <div class="ba-tooltip ba-tooltip-static" id="baMonthTip">Tap a month for details</div>
      <footer class="ba-card-foot tight">
        <div><strong><?= (int)array_sum(array_column($ax_monthly,'total')) ?></strong><span>6-mo total</span></div>
        <div><strong><?= (int)array_sum(array_column($ax_monthly,'won')) ?></strong><span>Won</span></div>
      </footer>
    </article>

    <article class="ba-card">
      <header class="ba-card-head">
        <div>
          <h3>Locations</h3>
          <p>Top neighbourhoods</p>
        </div>
      </header>
      <div class="ba-places">
        <?php if (empty($ax_places)): ?>
          <p class="ba-empty">No location data yet.</p>
        <?php else: foreach ($ax_places as $i => $pl):
          $pct = $ax_place_max > 0 ? round(($pl['total'] / $ax_place_max) * 100) : 0;
          $share = $ax_total > 0 ? round(($pl['total'] / $ax_total) * 100) : 0;
          $win = $pl['total'] > 0 ? round(($pl['won'] / $pl['total']) * 100) : 0;
        ?>
          <div class="ba-place">
            <div class="ba-place-rank"><?= $i + 1 ?></div>
            <div class="ba-place-body">
              <div class="ba-place-top">
                <strong><?= e($pl['place']) ?></strong>
                <span><?= (int)$pl['total'] ?> · <?= $share ?>%</span>
              </div>
              <div class="ba-bar-track sm"><div class="ba-bar-fill" style="width:<?= $pct ?>%"></div></div>
              <div class="ba-place-meta"><?= $win ?>% won · <?= e($fmt_rwf($pl['value'])) ?> RWF</div>
            </div>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </article>

    <article class="ba-card">
      <header class="ba-card-head">
        <div>
          <h3>Timing</h3>
          <p>Weekdays · peak <?= e($ax_peak_day) ?></p>
        </div>
      </header>
      <div class="ba-weekdays">
        <?php foreach ($ax_weekdays as $wd):
          $h = $ax_wd_max > 0 ? max(8, round(($wd['total'] / $ax_wd_max) * 100)) : 8;
          $isPeak = $wd['label'] === $ax_peak_day && $ax_peak_cnt > 0;
        ?>
          <div class="ba-wd<?= $isPeak ? ' is-peak' : '' ?>" title="<?= e($wd['label']) ?>: <?= (int)$wd['total'] ?> bookings">
            <div class="ba-wd-bar-wrap"><span style="height:<?= $h ?>%"></span></div>
            <strong><?= (int)$wd['total'] ?></strong>
            <span><?= e($wd['label']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </article>
  </div>
</section>

<p class="rp-section-label">Team</p>
  <div class="rp-group rp-team">
    <?php if (empty($top_agents)): ?>
      <div class="rp-empty">No team members yet.</div>
    <?php else: foreach ($top_agents as $i => $ag):
      $perf = $ag['total'] > 0 ? round(($ag['completed'] / $ag['total']) * 100) : 0;
      $initial = strtoupper(substr(trim($ag['name']), 0, 1));
    ?>
      <div class="rp-team-row">
        <span class="rp-team-rank"><?= $i + 1 ?></span>
        <span class="rp-team-av"><?= e($initial) ?></span>
        <div class="rp-row-body">
          <strong><?= e($ag['name']) ?></strong>
          <span><?= (int)$ag['completed'] ?> completed · <?= (int)$ag['pending'] ?> pending</span>
          <div class="rp-progress"><span style="width:<?= $perf ?>%"></span></div>
        </div>
        <div class="rp-team-stats">
          <em><?= (int)$ag['total'] ?></em>
          <span><?= $perf ?>%</span>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>

<script>
(function(){
  var tip = document.getElementById('baTrendTip');
  var trend = document.getElementById('baTrend');
  if (tip && trend) {
    trend.querySelectorAll('.ba-trend-point').forEach(function(pt){
      pt.addEventListener('mouseenter', function(){
        tip.hidden = false;
        tip.innerHTML =
          '<strong>' + pt.dataset.full + '</strong>' +
          '<span>Total <b>' + pt.dataset.total + '</b></span>' +
          '<span>Won <b>' + pt.dataset.won + '</b></span>' +
          '<span>Pending <b>' + pt.dataset.pending + '</b></span>' +
          '<span>Value <b>' + pt.dataset.value + ' RWF</b></span>';
        var svg = trend.querySelector('svg');
        var box = trend.getBoundingClientRect();
        var svgBox = svg.getBoundingClientRect();
        var cx = parseFloat(pt.getAttribute('cx'));
        var cy = parseFloat(pt.getAttribute('cy'));
        var x = ((cx / 560) * svgBox.width) - 70;
        var y = ((cy / 168) * svgBox.height) - 78;
        tip.style.left = Math.min(box.width - 168, Math.max(6, x)) + 'px';
        tip.style.top = Math.max(4, y) + 'px';
        trend.querySelectorAll('.ba-trend-point').forEach(function(p){ p.classList.remove('is-active'); });
        pt.classList.add('is-active');
      });
      pt.addEventListener('mouseleave', function(){
        tip.hidden = true;
        pt.classList.remove('is-active');
      });
    });
  }
  var monthTip = document.getElementById('baMonthTip');
  document.querySelectorAll('.ba-month').forEach(function(btn){
    function show(){
      if (!monthTip) return;
      monthTip.innerHTML =
        '<strong>' + btn.dataset.full + '</strong> · ' +
        btn.dataset.total + ' total · ' +
        btn.dataset.won + ' won · ' +
        btn.dataset.open + ' open · ' +
        btn.dataset.value + ' RWF';
      document.querySelectorAll('.ba-month').forEach(function(b){ b.classList.remove('is-active'); });
      btn.classList.add('is-active');
    }
    btn.addEventListener('mouseenter', show);
    btn.addEventListener('focus', show);
    btn.addEventListener('click', show);
  });
})();
</script>
<?php include __DIR__ . '/../includes/dash-end.php'; ?>
