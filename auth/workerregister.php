<?php
/**
 * /worker-register → homepage job-seeker register modal.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

if (isLoggedIn()) {
    redirect(BASE_URL . '/apply');
}

$params = ['worker-register' => '1'];
if (!empty($_GET['next']) && is_string($_GET['next'])) {
    $params['next'] = $_GET['next'];
}
redirect(rtrim(BASE_URL, '/') . '/?' . http_build_query($params) . '#worker-register');
