<?php
/**
 * /worker-login → homepage job-seeker login modal.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

if (isLoggedIn()) {
    redirect(BASE_URL . clean_redirect($_SESSION['user_role'] ?? 'provider'));
}

$params = ['worker-login' => '1'];
if (!empty($_GET['next']) && is_string($_GET['next'])) {
    $params['next'] = $_GET['next'];
}
if (($_GET['register'] ?? '') === '1') {
    unset($params['worker-login']);
    $params['worker-register'] = '1';
    $hash = 'worker-register';
} else {
    $hash = 'worker-login';
}

redirect(rtrim(BASE_URL, '/') . '/?' . http_build_query($params) . '#' . $hash);
