<?php
/**
 * Shared public site header — same markup/behavior as the homepage.
 * Optional: $nav_active = home|find-worker|career|services|stories|contact|faq
 */
$nav_active = $nav_active ?? '';
$base = rtrim(BASE_URL, '/');
$logo = $base . '/Image/icon/homehelp_logo_transparent_dark.svg';

$is = function (string $key) use ($nav_active): string {
  return $nav_active === $key ? ' active' : '';
};

if (empty($GLOBALS['__hh_public_glass_shell'])) {
  $GLOBALS['__hh_public_glass_shell'] = true;
}
echo '<link rel="stylesheet" href="' . htmlspecialchars($base) . '/assets/css/site-nav.css?v=3"/>';
if (empty($GLOBALS['__hh_skip_landing_light'])) {
  echo '<link rel="stylesheet" href="' . htmlspecialchars($base) . '/assets/css/landing-light.css?v=3"/>';
}
?>
<nav class="navbar" id="navbar">
  <div class="container">
    <div class="navbar-inner">
      <a href="<?= $base ?>/" class="nav-logo">
        <img src="<?= $logo ?>" alt="Home Help Logo"/>
        <span class="nav-logo-text">HomeHelp</span>
      </a>
      <ul class="nav-links">
        <li><a href="<?= $base ?>/find-worker" class="<?= trim($is('find-worker')) ?>">Find Workers</a></li>
        <li><a href="<?= $base ?>/career" class="<?= trim($is('career')) ?>">Career</a></li>
        <li><a href="<?= $base ?>/#home-services" class="<?= trim($is('services')) ?>">Services</a></li>
        <li><a href="<?= $base ?>/#testimonials" class="<?= trim($is('stories')) ?>">Stories</a></li>
        <li><a href="<?= $base ?>/#contact" class="<?= trim($is('contact')) ?>">Contact</a></li>
      </ul>
      <div class="nav-cta">
        <a href="<?= $base ?>/worker-login" class="nav-login" data-open-worker-login>Login</a>
        <a href="<?= $base ?>/worker-register" class="nav-register" data-open-worker-register>Register</a>
        <a href="<?= $base ?>/login" class="btn-find-worker" data-open-login>Hire Now</a>
      </div>
      <button class="hamburger" id="hamburger" aria-label="Menu" type="button">
        <span></span><span></span><span></span>
      </button>
    </div>
  </div>
</nav>

<div class="mobile-menu" id="mobileMenu">
  <a href="<?= $base ?>/find-worker" class="mob-link<?= $is('find-worker') ?>">Find Workers</a>
  <a href="<?= $base ?>/career" class="mob-link<?= $is('career') ?>">Career</a>
  <a href="<?= $base ?>/#home-services" class="mob-link<?= $is('services') ?>">Services</a>
  <a href="<?= $base ?>/#testimonials" class="mob-link<?= $is('stories') ?>">Stories</a>
  <a href="<?= $base ?>/#contact" class="mob-link<?= $is('contact') ?>">Contact</a>
  <a href="<?= $base ?>/worker-login" class="mob-link" data-open-worker-login>Login</a>
  <a href="<?= $base ?>/worker-register" class="mob-link" data-open-worker-register>Register</a>
  <div class="mobile-menu-footer">
    <a href="<?= $base ?>/login" class="btn-find-worker" data-open-login>Hire Now</a>
  </div>
</div>
<script src="<?= $base ?>/assets/js/site-nav.js" defer></script>
