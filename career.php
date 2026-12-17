<?php
require_once 'config/db.php';
require_once 'config/config.php';

$services = [];
if (defined('HH_DB_OK') && HH_DB_OK && $conn) {
    $svc_res = $conn->query("
        SELECT id, name, description, icon
        FROM services
        WHERE status = 'active'
        ORDER BY sort_order ASC, id ASC
    ");
    $services = $svc_res ? $svc_res->fetch_all(MYSQLI_ASSOC) : [];
}

function career_image(string $name): string {
    $n = strtolower($name);
    if (strpos($n, 'nanny') !== false || strpos($n, 'child') !== false || strpos($n, 'babysit') !== false) return 'Image/service-nanny.jpg';
    if (strpos($n, 'chef') !== false || strpos($n, 'cook') !== false) return 'Image/service-chef.jpg';
    if (strpos($n, 'care') !== false) return 'Image/service-caregiver.jpg';
    if (strpos($n, 'laundry') !== false || strpos($n, 'iron') !== false) return 'Image/service-laundry.jpg';
    if (strpos($n, 'garden') !== false) return 'Image/service-gardener.jpg';
    if (strpos($n, 'clean') !== false) return 'Image/service-cleaning.jpg';
    if (strpos($n, 'house') !== false || strpos($n, 'maid') !== false) return 'Image/service-housekeeping.jpg';
    return 'Image/service-housekeeping.jpg';
}

$job_cards = [];
if (!empty($services)) {
    foreach ($services as $svc) {
        $job_cards[] = [
            'id'   => (int)$svc['id'],
            'name' => $svc['name'],
            'desc' => $svc['description'] ?: 'Professional domestic work across Rwanda.',
            'img'  => career_image($svc['name']),
        ];
    }
} else {
    $job_cards = [
        ['id' => 0, 'name' => 'Nanny / Babysitter', 'desc' => 'Care for children in a loving household.', 'img' => 'Image/service-nanny.jpg'],
        ['id' => 0, 'name' => 'Housekeeper', 'desc' => 'Keep homes clean, tidy, and organized.', 'img' => 'Image/service-cleaning.jpg'],
        ['id' => 0, 'name' => 'Home Chef', 'desc' => 'Prepare daily meals for families.', 'img' => 'Image/service-chef.jpg'],
        ['id' => 0, 'name' => 'Caregiver', 'desc' => 'Support elderly or patients with daily needs.', 'img' => 'Image/service-caregiver.jpg'],
    ];
}

$nav_active = 'career';
$base = rtrim(BASE_URL, '/');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<?php $seo_keywords = 'domestic jobs Rwanda, find domestic work Kigali, nanny jobs Rwanda, housekeeping jobs Kigali, chef jobs Rwanda, caregiver jobs Rwanda, Home Help careers, apply for domestic work Rwanda'; ?>
<?php include __DIR__ . '/includes/seo-meta.php'; ?>
<meta name="description" content="Find domestic work in Rwanda. Join Home Help and connect with verified households looking for nannies, housekeepers, chefs, and caregivers."/>
<title>Career | Find Domestic Work in Rwanda — Home Help</title>
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
<link rel="stylesheet" href="<?= $base ?>/assets/css/homepage.css?v=62"/>
<link rel="stylesheet" href="<?= $base ?>/assets/css/career.css?v=2"/>
</head>
<body class="cr-page">

<?php
$GLOBALS['__hh_public_glass_shell'] = true;
$GLOBALS['__hh_skip_landing_light'] = true;
include __DIR__ . '/includes/public-header.php';
?>

<section class="cr-hero">
  <div class="container">
    <div class="cr-hero-inner reveal">
      <h1>Career.<span>Find work that fits.</span></h1>
      <p class="cr-hero-lead">Join Home Help and connect with verified households looking for nannies, housekeepers, chefs, and caregivers.</p>
      <div class="cr-hero-cta">
        <a href="<?= $base ?>/worker-register" class="btn-search-workers" data-open-worker-register>Apply now</a>
        <a href="#roles" class="btn-hero-ghost">Browse roles</a>
      </div>
    </div>
  </div>
</section>

<section class="cr-sec cr-sec--fill" id="roles">
  <div class="container">
    <div class="cr-sec-head reveal">
      <h2>Open roles.</h2>
      <p>Choose the work that matches your skills and schedule.</p>
    </div>
    <div class="cr-roles">
      <?php foreach ($job_cards as $job):
        $href = $job['id'] ? $base . '/worker-register?service=' . $job['id'] : $base . '/worker-register';
      ?>
      <a class="cr-role reveal" href="<?= htmlspecialchars($href) ?>" data-open-worker-register>
        <div class="cr-role-media">
          <img src="<?= $base ?>/<?= htmlspecialchars($job['img']) ?>" alt="<?= htmlspecialchars($job['name']) ?>" loading="lazy"/>
        </div>
        <div class="cr-role-body">
          <h3><?= htmlspecialchars($job['name']) ?></h3>
          <p><?= htmlspecialchars($job['desc']) ?></p>
          <span class="cr-role-link">Apply</span>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="cr-sec" id="how">
  <div class="container">
    <div class="cr-sec-head reveal">
      <h2>How it works.</h2>
      <p>From registration to your first day. A simple path.</p>
    </div>
    <div class="cr-steps reveal">
      <article class="cr-step">
        <span class="cr-step-n">1</span>
        <div>
          <h3>Create your account</h3>
          <p>Register as a job seeker with your name, email, and password. Free.</p>
        </div>
      </article>
      <article class="cr-step">
        <span class="cr-step-n">2</span>
        <div>
          <h3>Apply for a role</h3>
          <p>Pick a service, then add experience, availability, and location.</p>
        </div>
      </article>
      <article class="cr-step">
        <span class="cr-step-n">3</span>
        <div>
          <h3>We review you</h3>
          <p>Our team verifies your details and reaches out on WhatsApp.</p>
        </div>
      </article>
      <article class="cr-step">
        <span class="cr-step-n">4</span>
        <div>
          <h3>Start working</h3>
          <p>Get matched with a verified household and begin your new job.</p>
        </div>
      </article>
    </div>
  </div>
</section>

<section class="cr-sec cr-sec--fill" id="join">
  <div class="container">
    <div class="cr-split">
      <div class="cr-panel reveal">
        <h2>Why join.</h2>
        <p class="cr-panel-sub">Support through the process, not just a listing.</p>
        <div class="cr-benefit">
          <span class="cr-benefit-ico" aria-hidden="true"><i data-lucide="wallet"></i></span>
          <div>
            <h3>Free to register</h3>
            <p>No fees to create a profile or apply for jobs.</p>
          </div>
        </div>
        <div class="cr-benefit">
          <span class="cr-benefit-ico" aria-hidden="true"><i data-lucide="shield-check"></i></span>
          <div>
            <h3>Verified households</h3>
            <p>Every client is reviewed before you are matched.</p>
          </div>
        </div>
        <div class="cr-benefit">
          <span class="cr-benefit-ico" aria-hidden="true"><i data-lucide="message-circle"></i></span>
          <div>
            <h3>WhatsApp updates</h3>
            <p>Application status sent directly to your phone.</p>
          </div>
        </div>
        <div class="cr-benefit">
          <span class="cr-benefit-ico" aria-hidden="true"><i data-lucide="users"></i></span>
          <div>
            <h3>Real team support</h3>
            <p>A person reviews your file and guides hiring.</p>
          </div>
        </div>
      </div>

      <aside class="cr-panel reveal">
        <h2>To apply.</h2>
        <p class="cr-panel-sub">Basic requirements for all roles.</p>
        <div class="cr-req-list">
          <div class="cr-req-item"><i data-lucide="circle-check"></i>Rwandan National ID</div>
          <div class="cr-req-item"><i data-lucide="circle-check"></i>Phone with WhatsApp</div>
          <div class="cr-req-item"><i data-lucide="circle-check"></i>Relevant work experience</div>
          <div class="cr-req-item"><i data-lucide="circle-check"></i>References from past employers</div>
          <div class="cr-req-item"><i data-lucide="circle-check"></i>Background check readiness</div>
        </div>
        <p class="cr-req-note">Missing something? Apply anyway. We will tell you what to prepare.</p>
        <a href="<?= $base ?>/worker-register" class="btn-search-workers cr-req-btn" data-open-worker-register>Start application</a>
      </aside>
    </div>
  </div>
</section>

<section class="cr-sec" id="stories">
  <div class="container">
    <div class="cr-sec-head reveal">
      <h2>Workers who found work.</h2>
      <p>Stories from people who built steady jobs with Home Help.</p>
    </div>
    <div class="cr-quotes">
      <article class="cr-quote reveal">
        <p>“I applied on Home Help and got placed with a great family in less than a week. The team was patient and clear.”</p>
        <div class="cr-quote-author">
          <div class="cr-avatar">J</div>
          <div>
            <strong>Jean Claude Habimana</strong>
            <span>Housekeeper · Musanze</span>
          </div>
        </div>
      </article>
      <article class="cr-quote reveal">
        <p>“Registering was simple. Within three days someone called on WhatsApp and helped me find a nanny job in Kigali.”</p>
        <div class="cr-quote-author">
          <div class="cr-avatar">M</div>
          <div>
            <strong>Marie Uwimana</strong>
            <span>Nanny · Gasabo</span>
          </div>
        </div>
      </article>
      <article class="cr-quote reveal">
        <p>“I cooked for years without a formal way to find clients. Home Help gave me steady work every month.”</p>
        <div class="cr-quote-author">
          <div class="cr-avatar">P</div>
          <div>
            <strong>Patrick Nzeyimana</strong>
            <span>Home Chef · Kicukiro</span>
          </div>
        </div>
      </article>
    </div>
  </div>
</section>

<section class="cr-cta">
  <div class="cr-cta-inner reveal">
    <h2>Ready when you are.</h2>
    <p>Create a free profile in minutes. We’ll connect you with verified households.</p>
    <div class="cr-cta-actions">
      <a href="<?= $base ?>/worker-register" class="btn-search-workers" data-open-worker-register>Apply for a job</a>
      <a href="<?= $base ?>/worker-login" class="btn-hero-ghost" data-open-worker-login>Log in</a>
    </div>
  </div>
</section>

<?php include __DIR__ . '/includes/public-footer.php'; ?>
<?php
include __DIR__ . '/includes/worker-login-modal.php';
include __DIR__ . '/includes/worker-register-modal.php';
include __DIR__ . '/includes/client-login-modal.php';
include __DIR__ . '/includes/register-modal.php';
?>
<script>
document.querySelectorAll('a[href^="#"]').forEach(function(link){
  link.addEventListener('click', function(e){
    var href = link.getAttribute('href');
    if (!href || href === '#') return;
    var target = document.querySelector(href);
    if (target) { e.preventDefault(); target.scrollIntoView({behavior:'smooth', block:'start'}); }
  });
});
var observer = new IntersectionObserver(function(entries){
  entries.forEach(function(e){
    if (e.isIntersecting) { e.target.classList.add('visible'); observer.unobserve(e.target); }
  });
}, {threshold:0.12});
document.querySelectorAll('.reveal').forEach(function(el){ observer.observe(el); });
if (window.lucide) lucide.createIcons();
</script>
</body>
</html>
