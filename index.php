<?php
require_once 'config/db.php';
require_once 'config/config.php';

// ── CONTACT FORM HANDLER ──────────────────────────────────────
$contact_success = false;
$contact_error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_submit'])) {
    $first_name = trim(strip_tags($_POST['first_name'] ?? ''));
    $last_name  = trim(strip_tags($_POST['last_name']  ?? ''));
    $email      = trim(strip_tags($_POST['email']      ?? ''));
    $topic      = trim(strip_tags($_POST['topic']      ?? ''));
    $message    = trim(strip_tags($_POST['message']    ?? ''));
    $ip         = $_SERVER['REMOTE_ADDR'] ?? '';

    if (!$first_name || !$last_name || !$email || !$message) {
        $contact_error = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $contact_error = 'Please enter a valid email address.';
    } elseif (strlen($message) < 10) {
        $contact_error = 'Your message is too short. Please write at least 10 characters.';
    } elseif (!$conn) {
        $contact_error = 'Contact form is temporarily unavailable (database offline).';
    } else {
        $limit_check = $conn->prepare("
            SELECT COUNT(*) FROM contact_messages
            WHERE ip_address = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ");
        $limit_check->bind_param('s', $ip);
        $limit_check->execute();
        $recent_count = $limit_check->get_result()->fetch_row()[0];

        if ($recent_count >= 3) {
            $contact_error = 'Too many messages sent. Please try again later.';
        } else {
            $stmt = $conn->prepare("
                INSERT INTO contact_messages (first_name, last_name, email, topic, message, ip_address)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('ssssss', $first_name, $last_name, $email, $topic, $message, $ip);
            if ($stmt->execute()) {
                $contact_success = true;
                require_once __DIR__ . '/includes/mailer.php';
                $notify_to = defined('MAIL_CONTACT_EMAIL') ? MAIL_CONTACT_EMAIL : 'info@homehelp.rw';
                $topic_label = $topic !== '' ? $topic : 'General enquiry';
                $mail_subject = 'Contact: ' . $topic_label . ' — ' . $first_name . ' ' . $last_name;
                $mail_body = buildContactMessageEmailHTML([
                    'first_name' => $first_name,
                    'last_name'  => $last_name,
                    'email'      => $email,
                    'topic'      => $topic,
                    'message'    => $message,
                    'ip'         => $ip,
                ]);
                // Reply-To = sender so staff can reply directly
                sendBookingEmail($notify_to, $mail_subject, $mail_body, $email);
            } else {
                $contact_error = 'Something went wrong. Please try again.';
            }
        }
    }
}

// ── FETCH ACTIVE SERVICES ─────────────────────────────────────
$db_services = [];
$featured_workers_raw = [];
if ($conn) {
    $svc_res = $conn->query("
        SELECT id, name, description, icon, status
        FROM services
        WHERE status = 'active'
        ORDER BY sort_order ASC, id ASC
    ");
    $db_services = $svc_res ? $svc_res->fetch_all(MYSQLI_ASSOC) : [];

    // Avoid ANY_VALUE/GROUP BY — fails on some MariaDB/sql_mode setups and returns no rows.
    $fw_res = $conn->query("
        SELECT u.id, u.name, u.created_at, u.photo, u.profile_photo,
               s.name AS service_name,
               ja.full_name, ja.age, ja.location, ja.district,
               ja.experience, ja.bio, ja.availability, ja.expected_pay,
               ja.languages, ja.status AS app_status
        FROM users u
        LEFT JOIN job_applications ja
          ON ja.id = (
            SELECT ja2.id
            FROM job_applications ja2
            WHERE ja2.provider_id = u.id AND ja2.status = 'approved'
            ORDER BY ja2.created_at DESC, ja2.id DESC
            LIMIT 1
          )
        LEFT JOIN services s ON s.id = ja.service_id
        WHERE u.role = 'provider' AND u.status = 'active'
        ORDER BY u.created_at DESC
        LIMIT 8
    ");
    if (!$fw_res) {
        error_log('homepage featured workers query failed: ' . $conn->error);
        // Fallback: active providers even without an approved application row
        $fw_res = $conn->query("
            SELECT u.id, u.name, u.created_at, u.photo, u.profile_photo,
                   NULL AS service_name, NULL AS full_name, NULL AS age,
                   NULL AS location, NULL AS district, NULL AS experience,
                   NULL AS bio, NULL AS availability, NULL AS expected_pay,
                   NULL AS languages, NULL AS app_status
            FROM users u
            WHERE u.role = 'provider' AND u.status = 'active'
            ORDER BY u.created_at DESC
            LIMIT 8
        ");
    }
    $featured_workers_raw = $fw_res ? $fw_res->fetch_all(MYSQLI_ASSOC) : [];
}

// Static fallbacks so landing UI still renders without MySQL
if (!$db_services) {
    $db_services = [
        ['id' => 6,  'name' => 'Home Cleaning',  'description' => 'Professional home cleaning in Kigali.', 'icon' => 'sparkles', 'status' => 'active'],
        ['id' => 7,  'name' => 'Housekeeping',   'description' => 'Trusted housekeepers for your home.', 'icon' => 'house', 'status' => 'active'],
        ['id' => 9,  'name' => 'Home Chef',      'description' => 'Private chefs for home meals.', 'icon' => 'chef-hat', 'status' => 'active'],
        ['id' => 10, 'name' => 'Nanny',          'description' => 'Verified nannies and childcare.', 'icon' => 'baby', 'status' => 'active'],
        ['id' => 11, 'name' => 'Caregiver',      'description' => 'Compassionate in-home care.', 'icon' => 'heart-pulse', 'status' => 'active'],
        ['id' => 12, 'name' => 'Office Cleaning','description' => 'Commercial cleaning for offices.', 'icon' => 'building-2', 'status' => 'active'],
    ];
}

$homepage_services = array_slice($db_services, 0, 3);

function hh_worker_photo_url(array $w): string {
    $file = trim((string)($w['photo'] ?: ($w['profile_photo'] ?? '')));
    if ($file === '') return 'Image/profile-placeholder.png';
    if (preg_match('#^https?://#i', $file)) return $file;
    if (strpos($file, 'uploads/') === 0 || strpos($file, 'Image/') === 0) return $file;
    return 'uploads/avatars/' . ltrim($file, '/');
}
function hh_worker_parse_bio(?string $bio): array {
    $raw = html_entity_decode((string)$bio, ENT_QUOTES, 'UTF-8');
    $education = '';
    $about = '';
    if (preg_match('/EDUCATION:\s*([^\n\r]+)/i', $raw, $m)) $education = trim($m[1]);
    if (preg_match('/ABOUT:\s*(.+)$/is', $raw, $m)) {
        $about = trim($m[1]);
    } else {
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $keep = [];
        foreach ($lines as $line) {
            if (preg_match('/^(FULL NAME|PHONE|EMAIL|DOB|DOCS|EDUCATION|ABOUT)\s*:/i', $line)) continue;
            $keep[] = $line;
        }
        $about = trim(implode("\n", $keep));
    }
    return ['education' => $education, 'about' => $about];
}

$featured_workers = [];
foreach ($featured_workers_raw as $w) {
    $exp = trim((string)($w['experience'] ?? ''));
    if ($exp === '') {
        $exp_label = 'Experience on request';
    } elseif (stripos($exp, 'year') !== false) {
        $exp_label = $exp . (stripos($exp, 'experience') === false ? ' experience' : '');
    } else {
        $exp_label = $exp . ' years experience';
    }
    $parsed = hh_worker_parse_bio($w['bio'] ?? '');
    $place_parts = array_values(array_unique(array_filter([
        trim((string)($w['location'] ?? '')),
        trim((string)($w['district'] ?? '')),
    ])));
    $featured_workers[] = [
        'name'         => trim((string)($w['full_name'] ?? '')) ?: $w['name'],
        'role'         => $w['service_name'] ?: 'Domestic Worker',
        'exp'          => $exp_label,
        'age'          => $w['age'] ?? null,
        'place'        => implode(' · ', $place_parts),
        'availability' => trim((string)($w['availability'] ?? '')),
        'languages'    => trim((string)($w['languages'] ?? '')),
        'education'    => $parsed['education'],
        'pay'          => trim((string)($w['expected_pay'] ?? '')),
        'about'        => $parsed['about'],
        'verified'     => ($w['app_status'] ?? '') === 'approved',
        'img'          => hh_worker_photo_url($w),
    ];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Home Help Rwanda | Home Cleaning Kigali, Housekeeping, Nanny &amp; Domestic Services</title>
<meta name="description" content="Home Help is the best domestic services platform in Kigali, Rwanda. Book trusted home cleaners, housekeepers, nannies, home chefs and caregivers. Professional, affordable, and same-day service available. Free to register at homehelp.rw."/>
<meta name="author" content="HomeHelp Ltd"/>
<meta name="robots" content="index, follow"/>
<link rel="canonical" href="https://homehelp.rw/"/>
<?php include __DIR__ . '/includes/seo-meta.php'; ?>

<meta property="og:type"        content="website"/>
<meta property="og:url"         content="https://homehelp.rw/"/>
<meta property="og:title"       content="Home Help Rwanda | Home Cleaning Kigali &amp; Domestic Services"/>
<meta property="og:description" content="Book trusted home cleaners, housekeepers, nannies, home chefs and caregivers in Kigali and across Rwanda. Professional domestic services at affordable rates. Free to register at homehelp.rw."/>
<meta property="og:image"       content="https://homehelp.rw/Image/og-image.jpg"/>
<meta property="og:image:width"  content="1200"/>
<meta property="og:image:height" content="630"/>
<meta property="og:site_name"   content="Home Help Rwanda"/>
<meta property="og:locale"      content="en_RW"/>
<meta name="twitter:card"        content="summary_large_image"/>
<meta name="twitter:title"       content="Home Help Rwanda | Home Cleaning Kigali &amp; Domestic Services"/>
<meta name="twitter:description" content="Book home cleaners, housekeepers, nannies, home chefs and caregivers in Kigali Rwanda. Affordable, trusted domestic services. Register free at homehelp.rw."/>
<meta name="twitter:image"       content="https://homehelp.rw/Image/og-image.jpg"/>
<meta name="geo.region"      content="RW"/>
<meta name="geo.placename"   content="Kigali, Rwanda"/>
<meta name="geo.position"    content="-1.9441;30.0619"/>
<meta name="ICBM"            content="-1.9441, 30.0619"/>
<meta name="language"        content="English"/>
<meta name="google-site-verification" content="google05f1cf591a341011"/>
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "LocalBusiness",
  "name": "Home Help Rwanda",
  "description": "Rwanda's trusted marketplace for domestic services connecting households with verified nannies, housekeepers, chefs and caregivers.",
  "url": "https://homehelp.rw",
  "logo": "https://homehelp.rw/Image/homehelp-logo.png",

  "image": "https://homehelp.rw/Image/og-image.jpg",
  "telephone": "+250790533144",
  "email": "info@homehelp.rw",
  "address": {"@type":"PostalAddress","addressLocality":"Kigali","addressCountry":"RW"},
  "geo": {"@type":"GeoCoordinates","latitude":-1.9441,"longitude":30.0619},
  "openingHours": "Mo-Sa 07:00-19:00",
  "priceRange": "Free to register",
  "areaServed": "Rwanda",
  "serviceType": ["Home Cleaning Kigali","Housekeeping Services Kigali","Home Chef Kigali","Nanny Services Kigali","Caregiver Services Rwanda","Office Cleaning Rwanda","Maid Services Kigali","Domestic Workers Rwanda","Babysitter Kigali","Live-in Maid Rwanda"]
}
</script>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/homepage.css?v=64"/>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/heatwave.css"/>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/flex-carousel.css"/>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/glass-select.css"/>
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
</head>
<body>

<?php
$GLOBALS['__hh_public_glass_shell'] = true;
$GLOBALS['__hh_skip_landing_light'] = true;
$nav_active = 'home';
include __DIR__ . '/includes/public-header.php';
?>

<!-- HERO -->
<section class="hero" id="home">
  <div class="hero-heatwave" id="hero-heatwave" aria-hidden="true"></div>
  <div class="hero-veil" aria-hidden="true"></div>
  <div class="hero-inner">
    <h1 class="hero-title">Reliable home help.<span>Right at your doorstep.</span></h1>
    <p class="hero-lead">Trusted workers for busy mornings and quiet evenings across Rwanda.</p>
    <div class="hero-cta">
      <a href="/find-worker" class="btn-search-workers">Find a worker</a>
      <a href="#home-services" class="btn-hero-ghost">Explore services</a>
    </div>
  </div>
</section>

<?php
$needs_find_id = function ($needles) use ($db_services) {
  foreach ($db_services as $svc) {
    $name = strtolower($svc['name']);
    foreach ((array)$needles as $needle) {
      if (strpos($name, strtolower($needle)) !== false) return (int)$svc['id'];
    }
  }
  return 0;
};
$needs_services = [
  [
    'title' => 'Housemaids & Housekeepers',
    'blurb' => 'Daily household care',
    'img' => 'Image/slider/Slider_1.jpeg',
    'id' => $needs_find_id(['housekeep', 'housemaid', 'maid']),
  ],
  [
    'title' => 'Home Cleaners',
    'blurb' => 'Spotless rooms, every visit',
    'img' => 'Image/slider/Slider_2.jpeg',
    'id' => $needs_find_id(['clean']),
  ],
  [
    'title' => 'Nannies & Childcare',
    'blurb' => 'Trusted care for little ones',
    'img' => 'Image/slider/Slider_3.jpeg',
    'id' => $needs_find_id(['nanny', 'child', 'babysit']),
  ],
  [
    'title' => 'Cooks & Home Chefs',
    'blurb' => 'Meals made at home',
    'img' => 'Image/service-chef.jpg',
    'id' => $needs_find_id(['chef', 'cook']),
  ],
  [
    'title' => 'Caregivers',
    'blurb' => 'Compassionate in-home support',
    'img' => 'Image/service-caregiver.jpg',
    'id' => $needs_find_id(['care']),
  ],
  [
    'title' => 'Housekeeping',
    'blurb' => 'Keep your home running',
    'img' => 'Image/service-housekeeping.jpg',
    'id' => $needs_find_id(['housekeep', 'housemaid', 'maid']),
  ],
];
$flex_items_json = json_encode(array_map(static function ($svc) {
  return [
    'src' => $svc['img'],
    'alt' => $svc['title'],
    'title' => $svc['title'],
    'subtitle' => $svc['blurb'],
    'serviceId' => (int)($svc['id'] ?? 0),
  ];
}, $needs_services), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?>
<!-- HOME SERVICES -->
<section class="needs-section" id="home-services">
  <div class="needs-flex-shell reveal">
    <div id="services-flex-carousel" class="needs-flex-mount" data-items='<?= htmlspecialchars($flex_items_json, ENT_QUOTES, 'UTF-8') ?>'></div>
    <div class="needs-flex-hud" id="services-flex-hud" hidden>
      <div class="needs-flex-hud-card">
        <h3 class="needs-flex-hud-title" id="services-flex-title"></h3>
        <p class="needs-flex-hud-sub" id="services-flex-sub"></p>
        <div class="needs-flex-hud-actions">
          <a href="/register" class="needs-flex-btn needs-flex-btn--primary" id="services-flex-book" data-open-book>Book service</a>
          <a href="/find-worker" class="needs-flex-btn needs-flex-btn--ghost">Find workers</a>
        </div>
      </div>
    </div>
  </div>
</section>

<?php
$why_icon_svg = function (string $key): string {
  $icons = [
    'shield' => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 1 3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm-2 16-4-4 1.41-1.41L10 14.17l6.59-6.59L18 9l-8 8z"/></svg>',
    'target' => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.49 2 2 6.49 2 12s4.49 10 10 10 10-4.49 10-10S17.51 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8zm0-14c-3.31 0-6 2.69-6 6s2.69 6 6 6 6-2.69 6-6-2.69-6-6-6zm0 10c-2.21 0-4-1.79-4-4s1.79-4 4-4 4 1.79 4 4-1.79 4-4 4zm0-6c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2z"/></svg>',
    'badge'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 1 3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm-1.06 14.54L7.4 12l1.41-1.41 2.12 2.12 4.24-4.24 1.41 1.41-5.64 5.66z"/></svg>',
    'clean'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M19.36 2.72 20.78 4.14 15.06 9.85c.69.92 1.1 2.07 1.1 3.32 0 1.61-.69 3.05-1.77 4.06L19 21.89 17.89 23l-4.62-4.62c-.37.08-.75.12-1.14.12-3.31 0-6-2.69-6-6 0-1.61.69-3.05 1.77-4.06L2.11 2.61 3.22 1.5l5.62 5.62c.37-.08.75-.12 1.14-.12.55 0 1.08.08 1.58.22l7.8-5.5zM12 9c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>',
    'home'   => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/></svg>',
    'chef'   => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M8.1 13.34 3.91 9.16C2.35 7.59 2.35 5.06 3.91 3.5s4.09-1.56 5.66 0l.84.84.84-.84c1.56-1.56 4.09-1.56 5.66 0s1.56 4.09 0 5.66l-4.18 4.18L18 19.59 19.41 21 12 13.59 4.59 21 6 19.59l2.1-6.25zM12.71 5.75c-.39-.39-1.02-.39-1.41 0L8.84 8.2l2.12 2.12 2.46-2.46c.39-.39.39-1.02 0-1.41l-.71-.7z"/></svg>',
    'care'   => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>',
    'check'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>',
  ];
  return $icons[$key] ?? $icons['check'];
};
$why_service_icon = function ($name) {
  $n = strtolower($name);
  if (strpos($n, 'clean') !== false) return 'clean';
  if (strpos($n, 'chef') !== false || strpos($n, 'cook') !== false) return 'chef';
  if (strpos($n, 'house') !== false || strpos($n, 'maid') !== false) return 'home';
  if (strpos($n, 'nanny') !== false || strpos($n, 'care') !== false) return 'care';
  return 'check';
};
$why_services = [
  ['name' => 'Cleaning'],
  ['name' => 'Housekeeping'],
  ['name' => 'Chefs'],
];
if (!empty($homepage_services)) {
  $why_services = [];
  foreach (array_slice($homepage_services, 0, 3) as $svc) {
    $why_services[] = ['name' => $svc['name']];
  }
}
?>
<!-- WHY CHOOSING US -->
<section class="why-section" id="services">
  <div class="why-band">
    <div class="why-panel">
      <div class="container">
        <div class="why-panel-inner reveal">
          <div class="why-intro">
            <h2 class="why-intro-title">Built for trust.</h2>
          </div>
          <div class="why-features">
            <article class="why-feature why-feature--blue">
              <div class="why-feature-top">
                <div class="why-feature-icon why-feature-icon--blue" aria-hidden="true"><?= $why_icon_svg('shield') ?></div>
              </div>
              <div class="why-feature-copy">
                <h3>Trusted workers</h3>
                <p>Every worker is carefully selected and vetted before they join HomeHelp.</p>
              </div>
              <a class="why-feature-link" href="/find-worker">Learn more <span class="why-feature-chevron" aria-hidden="true">›</span></a>
            </article>
            <article class="why-feature why-feature--green">
              <div class="why-feature-top">
                <div class="why-feature-icon why-feature-icon--green" aria-hidden="true"><?= $why_icon_svg('target') ?></div>
              </div>
              <div class="why-feature-copy">
                <h3>Matched to you</h3>
                <p>We connect you with workers based on your schedule, location, and needs.</p>
              </div>
              <a class="why-feature-link" href="/find-worker">Learn more <span class="why-feature-chevron" aria-hidden="true">›</span></a>
            </article>
            <article class="why-feature why-feature--orange">
              <div class="why-feature-top">
                <div class="why-feature-icon why-feature-icon--orange" aria-hidden="true"><?= $why_icon_svg('badge') ?></div>
              </div>
              <div class="why-feature-copy">
                <h3>Quality you feel</h3>
                <p>Trained help that keeps standards high, visit after visit.</p>
              </div>
              <a class="why-feature-link" href="#home-services">Learn more <span class="why-feature-chevron" aria-hidden="true">›</span></a>
            </article>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- FEATURED WORKERS -->
<section class="featured-section" id="featured-workers">
  <div class="container">
    <div class="featured-head reveal">
      <div>
        <h2 class="featured-title">Featured workers.</h2>
        <p class="featured-sub">Discoverable profiles from workers available on HomeHelp.</p>
      </div>
      <a href="/find-worker" class="featured-browse">Browse all</a>
    </div>
    <?php if (empty($featured_workers)): ?>
      <p class="featured-sub reveal">No workers available yet. <a href="/find-worker" style="color:#0071e3;font-weight:600">Browse workers</a></p>
    <?php else: ?>
    <div class="featured-grid">
      <?php foreach ($featured_workers as $i => $w):
        $meta_bits = [$w['exp']];
        if (!empty($w['age'])) $meta_bits[] = (int)$w['age'] . ' yrs';
        if ($w['place'] !== '') $meta_bits[] = $w['place'];
        if ($w['availability'] !== '') $meta_bits[] = $w['availability'];
        if ($w['languages'] !== '') $meta_bits[] = $w['languages'];
        if ($w['education'] !== '') $meta_bits[] = $w['education'];
        if ($w['pay'] !== '') $meta_bits[] = $w['pay'];
        $meta_line = implode(' · ', $meta_bits);
      ?>
      <article class="featured-card reveal<?= $i % 4 === 0 ? '' : ' reveal-delay-' . min(3, $i % 4) ?>">
        <div class="featured-card-media">
          <img src="<?= htmlspecialchars($w['img']) ?>" alt="<?= htmlspecialchars($w['name']) ?>"/>
          <div class="featured-card-overlay">
            <div class="featured-card-name"><?= htmlspecialchars($w['name']) ?></div>
            <div class="featured-card-role"><?= htmlspecialchars($w['role']) ?></div>
            <p class="featured-card-meta" title="<?= htmlspecialchars($w['about'] !== '' ? $w['about'] : $meta_line) ?>"><?= htmlspecialchars($meta_line) ?></p>
            <div class="featured-card-actions">
              <a href="/find-worker" class="featured-card-btn">View profile</a>
              <a href="/register" class="featured-card-btn featured-card-btn--ghost" data-open-book>Book</a>
            </div>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<!-- MID CTA -->
<section class="hh-cta-band" aria-label="Get started">
  <div class="hh-cta-inner reveal">
    <h2 class="hh-cta-title">Your home, taken care of.</h2>
    <p class="hh-cta-sub">Browse verified workers or post what you need. HomeHelp connects you with people you can trust.</p>
    <div class="hh-cta-actions">
      <a href="/find-worker" class="btn-search-workers">Find a worker</a>
      <a href="/career" class="btn-hero-ghost">Join as a worker</a>
    </div>
  </div>
</section>

<?php
$testimonials = [
  [
    'quote' => 'I found a reliable housekeeper for my family within a week. Comparing experience was much easier. Our home finally felt settled again.',
    'name'  => 'Jeanine Uwase',
    'place' => 'Kigali',
    'img'   => 'Image/profile-placeholder.png',
  ],
  [
    'quote' => 'Creating my worker profile helped me present my skills professionally. I received a hiring request soon after and felt proud of my work.',
    'name'  => 'Claudine Mukamana',
    'place' => 'Musanze',
    'img'   => 'Image/profile-placeholder.png',
  ],
  [
    'quote' => 'Clear filters by district and category saved time when we needed a caregiver. The process felt calm, not complicated.',
    'name'  => 'Patrick Niyonsenga',
    'place' => 'Huye',
    'img'   => 'Image/profile-placeholder.png',
  ],
];
?>
<!-- TESTIMONIALS -->
<section class="testimonials" id="testimonials">
  <div class="container">
    <h2 class="testimonials-title reveal">Loved by families.</h2>
    <div class="testimonials-grid">
      <?php foreach ($testimonials as $i => $t): ?>
      <article class="testimonial-card reveal reveal-delay-<?= $i + 1 ?>">
        <p class="testimonial-text">&ldquo;<?= htmlspecialchars($t['quote']) ?>&rdquo;</p>
        <div class="testimonial-footer">
          <div class="testimonial-author">
            <img class="author-avatar" src="<?= htmlspecialchars($t['img']) ?>" alt="<?= htmlspecialchars($t['name']) ?>"/>
            <div class="author-info">
              <h5><?= htmlspecialchars($t['name']) ?></h5>
              <p><?= htmlspecialchars($t['place']) ?></p>
            </div>
          </div>
          <div class="testimonial-stars" aria-label="5 out of 5 stars">&#9733;&#9733;&#9733;&#9733;&#9733;</div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php
$faq_items = [
  ['q' => 'How do I register as a worker?', 'a' => 'Create a free Service Provider account, complete your profile, then apply for a job category under Career. Upload your ID and CV so our team can review your application.'],
  ['q' => 'How can I find a domestic worker?', 'a' => 'Use Find a Worker to browse verified profiles, filter by service and district, then send a hiring request from your client dashboard.'],
  ['q' => 'Is registration free?', 'a' => 'Yes. Registration is free for both households and workers. You only pay for the domestic services you book.'],
  ['q' => 'How are workers verified?', 'a' => 'Applicants submit national ID, CV, and references. Our team manually screens each application before a worker can be approved and listed.'],
  ['q' => 'How can I update my profile?', 'a' => 'Log in to your dashboard, open Profile, update your details or documents, then save. Changes appear after review when required.'],
  ['q' => 'How do hiring requests work?', 'a' => 'Clients submit a booking request with service type, location, and start date. Our team reviews it and updates you as the request moves through Pending, Under Review, and Approved.'],
  ['q' => 'How do I report a suspicious account?', 'a' => 'Contact us through the Contact form or WhatsApp support with the account details. We review reports quickly and take action when needed.'],
  ['q' => 'How does HomeHelp protect personal information?', 'a' => 'We store account data securely, limit access to authorized team members, and never sell personal information. See our Privacy Policy for full details.'],
];
?>
<!-- FAQ -->
<section class="faq" id="faq">
  <div class="container">
    <h2 class="faq-title reveal">Questions? Answers.</h2>
    <div class="faq-items reveal">
      <?php foreach ($faq_items as $i => $item): ?>
      <div class="faq-item<?= $i === 0 ? ' open' : '' ?>">
        <button class="faq-question" type="button" onclick="toggleFAQ(this)">
          <span><?= htmlspecialchars($item['q']) ?></span>
          <span class="faq-icon" aria-hidden="true"><i data-lucide="chevron-down"></i></span>
        </button>
        <div class="faq-answer<?= $i === 0 ? ' open' : '' ?>">
          <div class="faq-answer-inner"><?= htmlspecialchars($item['a']) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- CONTACT -->
<section class="contact" id="contact">
  <div class="container">
    <div class="contact-head reveal">
      <h2 class="contact-title">We&#8217;re here to help.</h2>
      <p class="contact-sub">Have a question or need support? Reach out and our team will respond promptly.</p>
    </div>
    <div class="contact-inner">
      <div class="contact-info-card reveal">
        <div class="contact-items">
          <div class="contact-item">
            <div class="contact-item-icon contact-item-icon--red" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5A2.5 2.5 0 1 1 12 6a2.5 2.5 0 0 1 0 5.5z"/></svg>
            </div>
            <div class="contact-item-body"><h5>Location</h5><p>Kigali, Rwanda</p></div>
          </div>
          <div class="contact-item">
            <div class="contact-item-icon contact-item-icon--whatsapp" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.435 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/></svg>
            </div>
            <div class="contact-item-body"><h5>WhatsApp</h5><p><a href="https://wa.me/250790533144">+250 790 533 144</a></p></div>
          </div>
          <div class="contact-item">
            <div class="contact-item-icon contact-item-icon--blue" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="currentColor"><path d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4-8 5L4 8V6l8 5 8-5v2z"/></svg>
            </div>
            <div class="contact-item-body"><h5>Email</h5><p><a href="mailto:info@homehelp.rw">info@homehelp.rw</a></p></div>
          </div>
          <div class="contact-item">
            <div class="contact-item-icon contact-item-icon--orange" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="currentColor"><path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm.5-13H11v6l5.25 3.15.75-1.23-4.5-2.67V7z"/></svg>
            </div>
            <div class="contact-item-body"><h5>Working Hours</h5><p>Mon to Sat: 7:00 AM to 7:00 PM</p></div>
          </div>
        </div>
        <div class="contact-info-media">
          <img src="Image/contact-kigali.jpg" alt="Kigali, Rwanda — Home Help serves households across the city"/>
        </div>
      </div>
      <div class="contact-form reveal reveal-delay-2">
        <h3 class="contact-form-title">Send Us a Message</h3>

        <?php if($contact_success): ?>
          <div class="contact-alert success">
            <i data-lucide="circle-check"></i>
            <div>
              <strong>Message sent successfully!</strong>
              <div style="margin-top:3px;font-weight:500">Thank you! We will get back to you shortly.</div>
            </div>
          </div>
        <?php endif; ?>

        <?php if($contact_error): ?>
          <div class="contact-alert error">
            <i data-lucide="circle-alert"></i>
            <span><?= htmlspecialchars($contact_error) ?></span>
          </div>
        <?php endif; ?>

        <?php if(!$contact_success): ?>
        <form method="POST" action="#contact" id="contactForm">
          <div class="form-row">
            <div class="form-group">
              <label>First Name *</label>
              <input type="text" name="first_name" placeholder="Amina" value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>" required/>
            </div>
            <div class="form-group">
              <label>Last Name *</label>
              <input type="text" name="last_name" placeholder="Uwase" value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>" required/>
            </div>
          </div>
          <div class="form-group">
            <label>Email Address *</label>
            <input type="email" name="email" placeholder="you@example.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required/>
          </div>
          <div class="form-group">
            <label>Topic</label>
            <?php
              $topics = ['Book a Service','Job Application Help','Account Issue','Partnership','Other'];
              $topic_val = (string)($_POST['topic'] ?? '');
              $topic_label = $topic_val !== '' ? $topic_val : 'Select a topic...';
            ?>
            <div class="glass-select" data-glass-select>
              <input type="hidden" name="topic" value="<?= htmlspecialchars($topic_val) ?>"/>
              <button type="button" class="glass-select-trigger" aria-haspopup="listbox" aria-expanded="false">
                <span class="glass-select-label<?= $topic_val === '' ? ' is-placeholder' : '' ?>" data-glass-label><?= htmlspecialchars($topic_label) ?></span>
                <svg class="glass-select-chevron" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
              </button>
              <div class="glass-select-menu" role="listbox" hidden>
                <?php foreach ($topics as $t): ?>
                <button type="button" class="glass-select-option<?= $topic_val === $t ? ' is-active' : '' ?>" data-value="<?= htmlspecialchars($t) ?>" role="option"><?= htmlspecialchars($t) ?></button>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <div class="form-group">
            <label>Message *</label>
            <textarea name="message" placeholder="How can we help you?" required><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
          </div>
          <input type="hidden" name="contact_submit" value="1"/>
          <button type="submit" class="contact-submit">Send Message <i data-lucide="arrow-right"></i></button>
        </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<!-- FOOTER -->
<footer class="footer">
  <div class="container">
    <div class="footer-grid">
      <div>
        <a href="#home" class="footer-brand">
          <img src="Image/icon/homehelp_logo_transparent_dark.svg" alt="Home Help"/>
          <span>HomeHelp</span>
        </a>
        <p class="footer-desc">Rwanda&#8217;s trusted marketplace for domestic services, connecting households with verified workers across the country.</p>
        <div class="social-links">
          <a class="social-link" href="https://www.facebook.com/" target="_blank" rel="noopener" aria-label="Facebook">
            <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M14 13.5h2.5l1-4H14v-2c0-1.03 0-2 2-2h1.5V2.14C17.026 2.087 15.824 2 14.647 2 11.928 2 10 3.657 10 6.7v2.8H7v4h3V22h4z"/></svg>
          </a>
          <a class="social-link" href="https://www.instagram.com/" target="_blank" rel="noopener" aria-label="Instagram">
            <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M7.8 2h8.4C19.4 2 22 4.6 22 7.8v8.4a5.8 5.8 0 0 1-5.8 5.8H7.8C4.6 22 2 19.4 2 16.2V7.8A5.8 5.8 0 0 1 7.8 2m-.2 2A3.6 3.6 0 0 0 4 7.6v8.8C4 18.39 5.61 20 7.6 20h8.8a3.6 3.6 0 0 0 3.6-3.6V7.6C20 5.61 18.39 4 16.4 4H7.6m9.65 1.5a1.25 1.25 0 1 1 0 2.5 1.25 1.25 0 0 1 0-2.5M12 7a5 5 0 1 1 0 10 5 5 0 0 1 0-10m0 2a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/></svg>
          </a>
          <a class="social-link" href="https://x.com/" target="_blank" rel="noopener" aria-label="X">
            <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-4.714-6.231-5.401 6.231H2.743l7.727-8.835L1.254 2.25H8.08l4.264 5.686L18.244 2.25zm-1.161 17.52h1.833L7.084 4.126H5.117L17.083 19.77z"/></svg>
          </a>
          <a class="social-link" href="https://wa.me/250790533144" target="_blank" rel="noopener" aria-label="WhatsApp">
            <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.435 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/></svg>
          </a>
        </div>
      </div>
      <div class="footer-col">
        <h5>Services</h5>
        <ul class="footer-links">
          <li><a href="/home-cleaning">Home Cleaning Kigali</a></li>
          <li><a href="/housekeeping">Housekeeping</a></li>
          <li><a href="/home-chef">Home Chef</a></li>
          <li><a href="/nanny">Nanny &amp; Caregiver</a></li>
          <li><a href="/office-cleaning">Office Cleaning</a></li>
        </ul>
      </div>
      <div class="footer-col">
        <h5>Platform</h5>
        <ul class="footer-links">
          <li><a href="#home-services">Services</a></li>
          <li><a href="#testimonials">Stories</a></li>
          <li><a href="/career">Career</a></li>
          <li><a href="#contact">Contact</a></li>
        </ul>
      </div>
      <div class="footer-col">
        <h5>Account</h5>
        <ul class="footer-links">
          <li><a href="/worker-login" data-open-worker-login>Login</a></li>
          <li><a href="/worker-register" data-open-worker-register>Register</a></li>
          <li><a href="/login" data-open-login>Hire Login</a></li>
          <li><a href="/register" data-open-register>Hire Register</a></li>
          <li><a href="/admin-login" data-open-admin-login>Admin Login</a></li>
          <li><a href="/staff-login" data-open-staff-login>Team Login</a></li>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      <p>&#169; <?php echo date('Y'); ?> Home Help &middot; Rwanda</p>
      <div class="footer-bottom-links"><a href="/privacy">Privacy Policy</a><a href="/terms">Terms of Service</a></div>
    </div>
  </div>
</footer>

<script>
var observer=new IntersectionObserver(function(entries){entries.forEach(function(e){if(e.isIntersecting){e.target.classList.add('visible');observer.unobserve(e.target);}});},{threshold:0.12});
document.querySelectorAll('.reveal').forEach(function(el){observer.observe(el);});
function toggleFAQ(btn){var item=btn.parentElement;var answer=item.querySelector('.faq-answer');var isOpen=item.classList.contains('open');document.querySelectorAll('.faq-item').forEach(function(i){i.classList.remove('open');i.querySelector('.faq-answer').classList.remove('open');});if(!isOpen){item.classList.add('open');answer.classList.add('open');}}
document.querySelectorAll('a[href^="#"]').forEach(function(link){link.addEventListener('click',function(e){var href=link.getAttribute('href');if(!href||href==='#')return;var target=document.querySelector(href);if(target){e.preventDefault();target.scrollIntoView({behavior:'smooth',block:'start'});}});});
if(window.lucide){lucide.createIcons();}

</script>
<?php
include __DIR__ . '/includes/worker-login-modal.php';
include __DIR__ . '/includes/worker-register-modal.php';
include __DIR__ . '/includes/client-login-modal.php';
include __DIR__ . '/includes/register-modal.php';
include __DIR__ . '/includes/admin-login-modal.php';
include __DIR__ . '/includes/staff-login-modal.php';
include __DIR__ . '/includes/book-modal.php';
include __DIR__ . '/includes/chatbot-widget.php';
include __DIR__ . '/includes/analytics-tracker.php';
?>
<script src="<?= BASE_URL ?>/assets/js/glass-select.js" defer></script>
<script src="<?= BASE_URL ?>/assets/js/heatwave.bundle.js" defer></script>
<script src="<?= BASE_URL ?>/assets/js/flex-carousel.bundle.js" defer></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var heatMount = document.getElementById('hero-heatwave');
  if (heatMount && window.Heatwave && window.Heatwave.init) {
    window.Heatwave.init(heatMount, {
      colors: ['#007aff', '#5ac8fa', '#34c759', '#64d2ff', '#b0d4ff'],
      backgroundColor: '#ffffff',
      source: 'bottom',
      spacing: 1,
      spread: 1,
      heat: 0.55,
      speed: 1,
      mouseInteraction: true,
      clickWave: true,
      tilt: 0,
      stretch: 1,
      sharpness: 1.1,
      fill: 0,
      haze: 0,
      shimmer: 0,
      grain: 0.05,
      fade: 0,
      opacity: 0.55,
      intro: true,
      mouseStrength: 0.75
    });
  }

  var mount = document.getElementById('services-flex-carousel');
  if (!mount || !window.FlexCarousel || !window.FlexCarousel.init) return;
  var items = [];
  try { items = JSON.parse(mount.getAttribute('data-items') || '[]'); } catch (e) { items = []; }
  if (!items.length) return;
  var hud = document.getElementById('services-flex-hud');
  var titleEl = document.getElementById('services-flex-title');
  var subEl = document.getElementById('services-flex-sub');
  var bookEl = document.getElementById('services-flex-book');
  var shell = mount.closest('.needs-flex-shell');

  function syncHud(item) {
    if (!item || !hud) return;
    if (titleEl) titleEl.textContent = item.title || item.alt || '';
    if (subEl) subEl.textContent = item.subtitle || '';
    if (bookEl) {
      if (item.serviceId) bookEl.setAttribute('data-book-service', String(item.serviceId));
      else bookEl.removeAttribute('data-book-service');
    }
    hud.hidden = false;
    hud.classList.add('is-visible');
  }

  syncHud(items[0]);

  window.FlexCarousel.init(mount, {
    items: items,
    preset: 'liquid',
    intro: 'rise',
    cardHeight: 0.52,
    gap: 12,
    squeeze: 0.2,
    focusOnClick: true,
    captions: false,
    fit: 'natural',
    radius: 22,
    autoplay: true,
    interval: 4,
    captureWheel: true,
    onChange: function (index, item) { syncHud(item || items[index]); },
    onSelect: function (index, item) {
      syncHud(item || items[index]);
      if (shell) shell.classList.add('is-focused');
    }
  });

  if (shell) {
    shell.addEventListener('pointerenter', function () { shell.classList.add('is-hot'); });
    shell.addEventListener('pointerleave', function () {
      shell.classList.remove('is-hot');
      shell.classList.remove('is-focused');
    });
  }
});
</script>
</body>
</html>