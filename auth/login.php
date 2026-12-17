<?php
/**
 * /login → homepage hire login modal (keeps next / register query params).
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

if (isLoggedIn()) {
    redirect(BASE_URL . clean_redirect($_SESSION['user_role'] ?? 'client'));
}

$params = [];
if (!empty($_GET['next']) && is_string($_GET['next'])) {
    $params['next'] = $_GET['next'];
}
if (($_GET['register'] ?? '') === '1') {
    $params['register'] = '1';
    $hash = 'register';
} else {
    $params['login'] = '1';
    $hash = 'login';
}

$qs = $params ? ('?' . http_build_query($params)) : '';
redirect(rtrim(BASE_URL, '/') . '/' . $qs . '#' . $hash);
