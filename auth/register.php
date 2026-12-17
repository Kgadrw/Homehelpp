<?php
/**
 * /register → homepage hire register modal.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

if (isLoggedIn()) {
    redirect(BASE_URL . clean_redirect($_SESSION['user_role'] ?? 'client'));
}

$params = ['register' => '1'];
if (!empty($_GET['next']) && is_string($_GET['next'])) {
    $params['next'] = $_GET['next'];
}
redirect(rtrim(BASE_URL, '/') . '/?' . http_build_query($params) . '#register');
