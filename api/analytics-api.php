<?php
/**
 * First-party usage analytics API.
 * POST action=event  {csrf_token?, visitor_id, event, path?, referrer?, meta?}
 * GET  action=ping   health check
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function hh_analytics_json($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function hh_analytics_schema(mysqli $conn): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $conn->query("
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
}

if (!$conn instanceof mysqli) {
    hh_analytics_json(['ok' => false, 'error' => 'unavailable'], 503);
}

hh_analytics_schema($conn);

$action = $_GET['action'] ?? $_POST['action'] ?? '';

if ($action === 'ping') {
    hh_analytics_json(['ok' => true]);
}

if ($action === 'event' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $json = [];
    if ($raw && str_starts_with(ltrim($raw), '{')) {
        $json = json_decode($raw, true) ?: [];
    }
    $src = array_merge($_POST, is_array($json) ? $json : []);

    $visitor = preg_replace('/[^a-f0-9\-]/i', '', (string)($src['visitor_id'] ?? ''));
    if (strlen($visitor) < 16 || strlen($visitor) > 36) {
        hh_analytics_json(['ok' => false, 'error' => 'bad visitor'], 400);
    }

    $event = strtolower(trim((string)($src['event'] ?? 'pageview')));
    $event = preg_replace('/[^a-z0-9_\-]/', '', $event);
    if ($event === '' || strlen($event) > 40) {
        hh_analytics_json(['ok' => false, 'error' => 'bad event'], 400);
    }

    $allowed = [
        'pageview', 'chat_open', 'chat_send', 'chat_faq',
        'login_open', 'register_open', 'book_open', 'find_worker',
        'apply_click', 'contact_submit', 'cta_click',
    ];
    if (!in_array($event, $allowed, true)) {
        hh_analytics_json(['ok' => false, 'error' => 'event not allowed'], 400);
    }

    $path = substr((string)($src['path'] ?? '/'), 0, 255);
    $path = preg_replace('/[^\w\-\/\.\?\=\&\%\#]/', '', $path) ?: '/';
    $referrer = substr((string)($src['referrer'] ?? ''), 0, 255);
    $meta = substr((string)($src['meta'] ?? ''), 0, 255);

    $userId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;

    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    if (str_contains((string)$ip, ',')) {
        $ip = trim(explode(',', (string)$ip)[0]);
    }
    $ipHash = $ip !== '' ? hash('sha256', $ip . '|hh-usage-v1') : '';

    $stmt = $conn->prepare("
        INSERT INTO platform_usage
            (visitor_id, event_type, path, referrer, meta, user_id, ip_hash)
        VALUES (?, ?, ?, ?, ?, NULLIF(?,0), NULLIF(?,''))
    ");
    if (!$stmt) {
        hh_analytics_json(['ok' => false, 'error' => 'db'], 500);
    }
    $ref = $referrer !== '' ? $referrer : '';
    $met = $meta !== '' ? $meta : '';
    $stmt->bind_param('sssssis', $visitor, $event, $path, $ref, $met, $userId, $ipHash);
    $ok = $stmt->execute();
    hh_analytics_json(['ok' => (bool)$ok]);
}

hh_analytics_json(['ok' => false, 'error' => 'unknown action'], 400);
