<?php
/**
 * Admin / team login — JSON for in-page modals.
 * POST portal=admin → admin role only
 * POST portal=staff → agent (team) role only
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

$portal = strtolower(trim((string)($_POST['portal'] ?? 'staff')));
$adminOnly = ($portal === 'admin');

if (isLoggedIn()) {
    $role = $_SESSION['user_role'] ?? '';
    if ($adminOnly && $role === 'admin') {
        echo json_encode(['ok' => true, 'redirect' => BASE_URL . '/admin']);
        exit;
    }
    if (!$adminOnly && $role === 'agent') {
        echo json_encode(['ok' => true, 'redirect' => BASE_URL . clean_redirect('agent')]);
        exit;
    }
}

$token = $_POST['csrf_token'] ?? '';
if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Session expired. Refresh the page and try again.']);
    exit;
}

$email = sanitize($_POST['email'] ?? '');
$pass  = $_POST['password'] ?? '';
$ip    = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$next  = $_POST['next'] ?? '';

if (!$email || !$pass) {
    echo json_encode(['ok' => false, 'error' => 'Please fill in all fields.']);
    exit;
}
if (isLoginBlocked($email, $ip)) {
    echo json_encode(['ok' => false, 'error' => 'Too many failed attempts. Please wait 15 minutes.']);
    exit;
}

if ($adminOnly) {
    $stmt = $conn->prepare("
        SELECT * FROM users
        WHERE email = ? AND role = 'admin' AND status = 'active'
        LIMIT 1
    ");
} else {
    $stmt = $conn->prepare("
        SELECT * FROM users
        WHERE email = ? AND role = 'agent' AND status = 'active'
        LIMIT 1
    ");
}
$stmt->bind_param('s', $email);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user || !password_verify($pass, $user['password'])) {
    logLoginAttempt($email, $ip);
    // Help admins who landed on the team portal by mistake
    if (!$adminOnly) {
        $chk = $conn->prepare("SELECT id FROM users WHERE email = ? AND role = 'admin' AND status = 'active' LIMIT 1");
        $chk->bind_param('s', $email);
        $chk->execute();
        if ($chk->get_result()->fetch_assoc()) {
            echo json_encode([
                'ok' => false,
                'error' => 'This is the Team portal. Administrators should use Admin Login instead.',
            ]);
            exit;
        }
    }
    echo json_encode([
        'ok' => false,
        'error' => $adminOnly
            ? 'Invalid admin email or password. Use an administrator account here.'
            : 'Invalid email or password. This portal is for team agents only.',
    ]);
    exit;
}

session_regenerate_id(true);
clearLoginAttempts($email);
$_SESSION['user_id']   = $user['id'];
$_SESSION['user_name'] = $user['name'];
$_SESSION['user_role'] = $user['role'];

$nextPath = (is_string($next) && $next !== '' && str_starts_with($next, '/') && !str_starts_with($next, '//'))
    ? (parse_url($next, PHP_URL_PATH) ?: '')
    : '';

if ($user['role'] === 'admin') {
    if (is_string($nextPath) && str_starts_with($nextPath, '/admin')) {
        echo json_encode(['ok' => true, 'redirect' => BASE_URL . $next]);
        exit;
    }
    echo json_encode(['ok' => true, 'redirect' => BASE_URL . '/admin']);
    exit;
}

if ($user['role'] === 'agent') {
    if (is_string($nextPath) && str_starts_with($nextPath, '/agent')) {
        echo json_encode(['ok' => true, 'redirect' => BASE_URL . $next]);
        exit;
    }
    echo json_encode(['ok' => true, 'redirect' => BASE_URL . '/agent']);
    exit;
}

echo json_encode(['ok' => true, 'redirect' => BASE_URL . clean_redirect($user['role'])]);
