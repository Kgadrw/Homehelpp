<?php
/**
 * /admin-login or /staff-login → homepage modal (admin vs team).
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

$reqPath  = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
$nextRaw  = $_GET['next'] ?? '';
$nextPath = (is_string($nextRaw) && $nextRaw !== '') ? (parse_url($nextRaw, PHP_URL_PATH) ?: '') : '';
$adminOnly = str_contains($reqPath, 'admin-login')
    || (is_string($nextPath) && str_starts_with($nextPath, '/admin'));

if (isLoggedIn()) {
    $role = $_SESSION['user_role'] ?? 'admin';
    if ($adminOnly && $role === 'admin') {
        redirect(BASE_URL . '/admin');
    }
    if (!$adminOnly && $role === 'agent') {
        redirect(BASE_URL . clean_redirect('agent'));
    }
    if (!$adminOnly && $role === 'admin') {
        redirect(BASE_URL . '/admin');
    }
}

$params = [];
if (!empty($nextRaw) && is_string($nextRaw)) {
    $params['next'] = $nextRaw;
}

if ($adminOnly) {
    $params['admin-login'] = '1';
    $hash = 'admin-login';
} else {
    $params['staff-login'] = '1';
    $hash = 'staff-login';
}

redirect(rtrim(BASE_URL, '/') . '/?' . http_build_query($params) . '#' . $hash);
