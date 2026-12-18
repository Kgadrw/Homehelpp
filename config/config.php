<?php
// ============================================================
//  Home Help — App Config & Helper Functions
//  File: config/config.php
//  DevGuide §1.4, §3.1, §5.2, §6.1, §10.2
//  HomeHelp Ltd · Rwanda 🇷🇼
// ============================================================

require_once __DIR__ . '/env.php';

// Optional legacy override (prefer .env)
if (is_file(__DIR__ . '/secrets.php')) {
    require_once __DIR__ . '/secrets.php';
}

// ── APP ─────────────────────────────────────────────────────
$__is_local = in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1', 'localhost:8000', '127.0.0.1:8000'], true)
    || str_starts_with($_SERVER['HTTP_HOST'] ?? '', 'localhost:')
    || str_starts_with($_SERVER['HTTP_HOST'] ?? '', '127.0.0.1:');
$__base_default = $__is_local
    ? ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost:8000'))
    : 'https://homehelp.rw';
if (!defined('BASE_URL'))  define('BASE_URL',  rtrim(hh_env('BASE_URL', $__base_default), '/'));
if (!defined('SITE_NAME')) define('SITE_NAME', hh_env('SITE_NAME', 'Home Help'));
if (!defined('SITE_URL'))  define('SITE_URL',  rtrim(hh_env('SITE_URL', 'https://homehelp.rw'), '/'));

// ── WHATSAPP ─────────────────────────────────────────────────
// Meta Cloud API (used by config helpers) + wa-api.me (includes/whatsapp.php)
if (!defined('WA_TOKEN'))        define('WA_TOKEN',        hh_env('WA_TOKEN'));
if (!defined('WA_PHONE_ID'))     define('WA_PHONE_ID',     hh_env('WA_PHONE_ID'));
if (!defined('WA_API_ME_TOKEN')) define('WA_API_ME_TOKEN', hh_env('WA_API_ME_TOKEN'));
if (!defined('ADMIN_WHATSAPP'))  define('ADMIN_WHATSAPP',  hh_env('ADMIN_WHATSAPP', '250790533144'));

// ── GOOGLE OAUTH ─────────────────────────────────────────────
if (!defined('GOOGLE_CLIENT_ID')) {
    define('GOOGLE_CLIENT_ID', hh_env('GOOGLE_CLIENT_ID'));
}
if (!defined('GOOGLE_CLIENT_SECRET')) {
    define('GOOGLE_CLIENT_SECRET', hh_env('GOOGLE_CLIENT_SECRET'));
}
// Must match Google Cloud Console authorized redirect URI exactly.
if (!defined('GOOGLE_REDIRECT_URI')) {
    define('GOOGLE_REDIRECT_URI', hh_env('GOOGLE_REDIRECT_URI', 'https://homehelp.rw/google-login'));
}

// ── SMTP / EMAIL ─────────────────────────────────────────────
if (!defined('SMTP_HOST'))         define('SMTP_HOST',         hh_env('SMTP_HOST', 'mail.homehelp.rw'));
if (!defined('SMTP_PORT'))         define('SMTP_PORT',         (int)hh_env('SMTP_PORT', '465'));
if (!defined('SMTP_USER'))         define('SMTP_USER',         hh_env('SMTP_USER', 'bookings@homehelp.rw'));
if (!defined('SMTP_PASS'))         define('SMTP_PASS',         hh_env('SMTP_PASS'));
if (!defined('MAIL_FROM_NAME'))    define('MAIL_FROM_NAME',    hh_env('MAIL_FROM_NAME', 'Home Help Rwanda'));
if (!defined('MAIL_CONTACT_EMAIL'))define('MAIL_CONTACT_EMAIL',hh_env('MAIL_CONTACT_EMAIL', 'info@homehelp.rw'));
if (!defined('MAIL_CONTACT_PHONE'))define('MAIL_CONTACT_PHONE',hh_env('MAIL_CONTACT_PHONE', '+250 790 533 144'));
if (!defined('MAIL_ADDRESS'))      define('MAIL_ADDRESS',      hh_env('MAIL_ADDRESS', 'Kigali, Rwanda'));

// ── FILE UPLOADS ─────────────────────────────────────────────
if (!defined('MAX_UPLOAD_SIZE')) {
    define('MAX_UPLOAD_SIZE', (int)hh_env('MAX_UPLOAD_SIZE', (string)(5 * 1024 * 1024)));
}

// ── SESSION ──────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        // Secure cookies on plain http://localhost are dropped by some browsers
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ── TIMEZONE ─────────────────────────────────────────────────
date_default_timezone_set('Africa/Kigali');


// ============================================================
//  HELPER FUNCTIONS  (DevGuide §3.1, §5.2, §6.1, §10.2)
// ============================================================

/**
 * Check if user is logged in.
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

/**
 * Login page path for a role.
 */
function login_path_for_role($role) {
    return match ($role) {
        'admin'    => '/admin-login',
        'agent'    => '/staff-login',
        'provider' => '/worker-login',
        default    => '/login',
    };
}

/**
 * Pick the right login page from the URL being protected.
 */
function login_path_for_request() {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    // /admin* must use admin-only login (agents cannot slip through to /agent)
    if (str_starts_with($path, '/admin')) {
        return '/admin-login';
    }
    if (str_starts_with($path, '/agent')) {
        return '/staff-login';
    }
    if (preg_match('#^/(provider-dashboard|apply|my-applications)(/|$)#', $path)) {
        return '/worker-login';
    }
    return '/login';
}

/**
 * Require login — redirect to the matching role login page.
 */
function requireLogin() {
    if (!isLoggedIn()) {
        redirect(BASE_URL . login_path_for_request() . '?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/'));
    }
}

/**
 * Require a specific role. Accepts string or array of roles.
 * Wrong role → matching login for the required area (so /admin asks for admin login,
 * instead of bouncing an agent into /agent).
 * Usage: requireRole('agent')  or  requireRole(['admin','agent'])
 */
function requireRole($role) {
    requireLogin();
    $allowed = is_array($role) ? $role : [$role];
    $current = $_SESSION['user_role'] ?? '';
    if (!in_array($current, $allowed, true)) {
        // Prefer the first required role's login so /admin stays on the admin path.
        // Clear the session first — otherwise staff-login sees an agent session and
        // bounces them straight back to /agent instead of showing the login form.
        $needed = is_array($role) ? ($role[0] ?? 'client') : $role;
        $next   = $_SERVER['REQUEST_URI'] ?? clean_redirect($needed);
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        redirect(BASE_URL . login_path_for_role($needed) . '?next=' . urlencode($next));
    }
}

/**
 * Sanitize user input for safe output/storage.
 * DevGuide §3.1
 */
function sanitize($input) {
    return htmlspecialchars(strip_tags(trim((string)$input)));
}

/**
 * Safe HTML output escape.
 */
function e($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

/**
 * Redirect and stop execution.
 */
function redirect($url) {
    header('Location: ' . $url);
    exit;
}

/**
 * Pretty-route path for a user role (used after login / when already authenticated).
 * admin → /admin | agent → /agent | client → /dashboard | provider → /provider-dashboard
 */
function clean_redirect($role) {
    $redirects = [
        'admin'    => '/admin',
        'agent'    => '/agent',
        'client'   => '/dashboard',
        'provider' => '/provider-dashboard',
    ];
    return $redirects[$role] ?? '/dashboard';
}

/**
 * Safe post-login redirect: honor ?next= only if it is a same-site path,
 * otherwise use the role dashboard.
 */
function post_login_redirect($role) {
    $next = $_GET['next'] ?? $_POST['next'] ?? '';
    if (is_string($next) && $next !== '' && str_starts_with($next, '/') && !str_starts_with($next, '//')) {
        redirect(BASE_URL . $next);
    }
    redirect(BASE_URL . clean_redirect($role));
}

/**
 * Resolve a Lucide icon name for a service (DB may still store emoji).
 */
function serviceLucideIcon(?string $icon, ?string $name = ''): string {
    $icon = trim((string)$icon);
    if ($icon !== '' && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $icon)) {
        return $icon;
    }

    $emoji_map = [
        '🏠' => 'house', '🧹' => 'sparkles', '👶' => 'baby', '👧' => 'baby',
        '👨‍🍳' => 'chef-hat', '🍳' => 'chef-hat', '🍽️' => 'utensils',
        '🤝' => 'heart-handshake', '🐾' => 'paw-print', '🛁' => 'bath',
        '🌿' => 'flower-2', '🔧' => 'wrench', '🚗' => 'car',
        '🏥' => 'heart-pulse', '📦' => 'package', '🎓' => 'graduation-cap',
        '👔' => 'briefcase', '👕' => 'shirt',
    ];
    if ($icon !== '' && isset($emoji_map[$icon])) {
        return $emoji_map[$icon];
    }

    $n = strtolower((string)$name);
    $name_map = [
        ['nanny', 'baby'], ['babysit', 'baby'], ['child', 'baby'],
        ['chef', 'chef-hat'], ['cook', 'chef-hat'], ['kitchen', 'utensils'],
        ['care', 'heart-handshake'], ['elder', 'heart-handshake'], ['nurse', 'heart-handshake'],
        ['pet', 'paw-print'], ['groom', 'paw-print'],
        ['garden', 'flower-2'], ['laundry', 'shirt'], ['driver', 'car'],
        ['office', 'building-2'], ['housekeep', 'sparkles'], ['clean', 'sparkles'],
        ['maid', 'sparkles'], ['house', 'house'],
    ];
    foreach ($name_map as [$kw, $lucide]) {
        if ($n !== '' && str_contains($n, $kw)) {
            return $lucide;
        }
    }
    return 'briefcase';
}

/** Lucide icons available in the admin service picker. */
function serviceIconOptions(): array {
    return [
        'house' => 'Home',
        'sparkles' => 'Cleaning',
        'baby' => 'Nanny / Childcare',
        'chef-hat' => 'Chef',
        'utensils' => 'Cooking',
        'heart-handshake' => 'Caregiving',
        'paw-print' => 'Pets',
        'flower-2' => 'Garden',
        'shirt' => 'Laundry',
        'car' => 'Driver',
        'building-2' => 'Office',
        'bath' => 'Bath / House',
        'wrench' => 'Maintenance',
        'briefcase' => 'General',
        'heart-pulse' => 'Health',
        'package' => 'Errands',
    ];
}

/**
 * Generate a secure random token.
 * DevGuide §3.1
 */
function generateToken() {
    return bin2hex(random_bytes(32));
}

// ── CSRF PROTECTION  (DevGuide §10.2) ────────────────────────
/**
 * Generate CSRF token (stored in session, one per session).
 * Add to every form: <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
 */
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token on POST.
 * Call at top of every POST handler: verifyCSRF();
 */
function verifyCSRF() {
    $token = $_POST['csrf_token'] ?? '';
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        die('CSRF validation failed. Please go back and try again.');
    }
}

// ── BRUTE-FORCE LOGIN PROTECTION  (DevGuide §10.1) ───────────
/**
 * Check if an email/IP has exceeded 5 failed login attempts in 15 minutes.
 */
function isLoginBlocked($email, $ip) {
    global $conn;
    $limit  = 5;
    $window = date('Y-m-d H:i:s', strtotime('-15 minutes'));
    $stmt = $conn->prepare(
        "SELECT COUNT(*) as cnt FROM login_attempts
         WHERE (email = ? OR ip_address = ?) AND attempted_at > ?"
    );
    $stmt->bind_param('sss', $email, $ip, $window);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return (int)$row['cnt'] >= $limit;
}

/**
 * Log a failed login attempt.
 */
function logLoginAttempt($email, $ip) {
    global $conn;
    $stmt = $conn->prepare("INSERT INTO login_attempts (email, ip_address) VALUES (?,?)");
    $stmt->bind_param('ss', $email, $ip);
    $stmt->execute();
}

/**
 * Clear login attempts after successful login.
 */
function clearLoginAttempts($email) {
    global $conn;
    $stmt = $conn->prepare("DELETE FROM login_attempts WHERE email = ?");
    $stmt->bind_param('s', $email);
    $stmt->execute();
}

// ── FILE UPLOAD  (DevGuide §5.2) ─────────────────────────────
/**
 * Safely upload a file. Returns stored relative path or throws Exception.
 * $file      = $_FILES['fieldname']
 * $targetDir = 'uploads/cv/'  or  'uploads/ids/'
 */
function uploadFile($file, $targetDir) {
    $allowedExt  = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
    $allowedMime = ['application/pdf', 'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'image/jpeg', 'image/png'];

    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $mime = mime_content_type($file['tmp_name']);

    if (!in_array($ext, $allowedExt)) {
        throw new Exception('File type not allowed. Accepted: PDF, DOC, DOCX, JPG, PNG.');
    }
    if (!in_array($mime, $allowedMime)) {
        throw new Exception('Invalid file format detected.');
    }
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        throw new Exception('File too large. Maximum size is 5 MB.');
    }

    $filename   = uniqid('hh_', true) . '.' . $ext;
    $targetPath = '../assets/' . $targetDir;

    if (!is_dir($targetPath)) {
        mkdir($targetPath, 0755, true);
    }

    $fullPath = $targetPath . $filename;
    if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
        throw new Exception('Upload failed. Please try again.');
    }

    return 'assets/' . $targetDir . $filename;
}

// ── WHATSAPP  (DevGuide §6.1) ────────────────────────────────
/**
 * Send a WhatsApp template message via Meta Cloud API.
 *
 * @param string $to          Recipient phone, digits only e.g. '250781234567'
 * @param string $templateName Approved Meta template name
 * @param array  $components  Template parameter components array
 * @return array              API response as array
 */
function sendWhatsAppMessage($to, $templateName, $components = []) {
    if (!WA_PHONE_ID || !WA_TOKEN) return [];

    $url  = 'https://graph.facebook.com/v21.0/' . WA_PHONE_ID . '/messages';
    $body = [
        'messaging_product' => 'whatsapp',
        'to'                => preg_replace('/\D/', '', $to),
        'type'              => 'template',
        'template'          => [
            'name'       => $templateName,
            'language'   => ['code' => 'en'],
            'components' => $components,
        ],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . WA_TOKEN,
        ],
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    return json_decode($response, true) ?? [];
}

/**
 * Notify agent + admin when a new booking is submitted.
 * DevGuide §6.2
 */
function sendBookingNotification($booking_id, $agent_id) {
    global $conn;

    $stmt = $conn->prepare(
        "SELECT b.*, s.name AS service_name, u.name AS client_name, u.phone AS client_phone
         FROM bookings b
         JOIN services s ON b.service_id = s.id
         JOIN users u    ON b.client_id  = u.id
         WHERE b.id = ?"
    );
    $stmt->bind_param('i', $booking_id);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
    if (!$booking) return;

    $components = [[
        'type'       => 'body',
        'parameters' => [
            ['type' => 'text', 'text' => $booking['client_name']],
            ['type' => 'text', 'text' => $booking['service_name']],
            ['type' => 'text', 'text' => $booking['location']],
            ['type' => 'text', 'text' => $booking['start_date']],
        ],
    ]];

    // Notify assigned agent
    if ($agent_id) {
        $agentStmt = $conn->prepare("SELECT whatsapp_number FROM agents WHERE user_id = ?");
        $agentStmt->bind_param('i', $agent_id);
        $agentStmt->execute();
        $agent = $agentStmt->get_result()->fetch_assoc();
        if ($agent && $agent['whatsapp_number']) {
            sendWhatsAppMessage($agent['whatsapp_number'], 'new_booking_request', $components);
        }
    }

    // Always notify admin
    sendWhatsAppMessage(ADMIN_WHATSAPP, 'new_booking_request', $components);

    // Log notification in DB
    logNotification($booking['client_id'] ?? null,
        'new_booking',
        "Your booking for {$booking['service_name']} on {$booking['start_date']} has been submitted and is under review."
    );
}

/**
 * Notify client when booking status changes.
 */
function notifyClientBookingStatus($booking_id, $new_status) {
    global $conn;

    $stmt = $conn->prepare(
        "SELECT b.*, s.name AS service_name, u.name AS client_name, u.phone AS client_phone, u.id AS client_id
         FROM bookings b
         JOIN services s ON b.service_id = s.id
         JOIN users u    ON b.client_id  = u.id
         WHERE b.id = ?"
    );
    $stmt->bind_param('i', $booking_id);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
    if (!$booking) return;

    $statusLabel = ucfirst(str_replace('_', ' ', $new_status));
    $message = "Your booking for {$booking['service_name']} has been {$statusLabel}.";

    if ($booking['client_phone']) {
        $components = [[
            'type'       => 'body',
            'parameters' => [
                ['type' => 'text', 'text' => $booking['client_name']],
                ['type' => 'text', 'text' => $booking['service_name']],
                ['type' => 'text', 'text' => $statusLabel],
            ],
        ]];
        sendWhatsAppMessage($booking['client_phone'], 'booking_status_update', $components);
    }

    logNotification($booking['client_id'], 'booking_' . $new_status, $message);
}

/**
 * Log notification to notifications table.
 */
function logNotification($user_id, $type, $message) {
    global $conn;
    if (!$user_id) return;
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, message) VALUES (?,?,?)");
    $stmt->bind_param('iss', $user_id, $type, $message);
    $stmt->execute();
}

// ── DISPLAY HELPERS ──────────────────────────────────────────
/**
 * Get unread notification count for current user.
 */
function unreadNotifCount() {
    global $conn;
    if (!isLoggedIn() || !$conn) return 0;
    $id   = (int)($_SESSION['user_id'] ?? 0);
    if ($id <= 0) return 0;
    $stmt = @$conn->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    if (!$stmt) return 0;
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) return 0;
    $res = $stmt->get_result();
    if (!$res) return 0;
    $row = $res->fetch_row();
    return (int)($row[0] ?? 0);
}

/**
 * Ensure contact_messages has chat columns (direction, admin_id).
 * Safe to call repeatedly; no-ops when columns already exist.
 */
function hh_ensure_contact_chat_schema($conn): void {
    static $done = false;
    if ($done || !$conn) return;
    $done = true;
    $cols = [];
    $res = @$conn->query('SHOW COLUMNS FROM contact_messages');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cols[strtolower((string)$row['Field'])] = true;
        }
    }
    if (!$cols) return;
    if (empty($cols['direction'])) {
        @$conn->query("ALTER TABLE contact_messages ADD COLUMN direction ENUM('in','out') NOT NULL DEFAULT 'in' AFTER message");
    }
    if (empty($cols['admin_id'])) {
        @$conn->query("ALTER TABLE contact_messages ADD COLUMN admin_id INT NULL DEFAULT NULL AFTER direction");
    }
}

/**
 * Render a status badge as HTML span.
 */
function statusBadge($status) {
    $map = [
        'pending'      => ['Pending',      '#F59E0B', '#FFF7ED'],
        'under_review' => ['Under Review', '#3B82F6', '#EFF6FF'],
        'approved'     => ['Approved',     '#10B981', '#ECFDF5'],
        'completed'    => ['Completed',    '#0D3B2E', '#D6EDE4'],
        'rejected'     => ['Rejected',     '#EF4444', '#FEF2F2'],
        'active'       => ['Active',       '#2E8B5F', '#D6EDE4'],
        'blocked'      => ['Blocked',      '#EF4444', '#FEF2F2'],
        'inactive'     => ['Inactive',     '#9CA3AF', '#F3F4F6'],
    ];
    $s = $map[$status] ?? [ucfirst($status), '#888', '#f3f4f6'];
    return '<span style="display:inline-block;padding:3px 10px;border-radius:99px;font-size:0.76rem;'
         . 'font-weight:700;background:' . $s[2] . ';color:' . $s[1] . ';">'
         . e($s[0]) . '</span>';
}

/**
 * Format currency in RWF.
 */
function formatRWF($amount) {
    if ($amount === null || $amount === '') return '—';
    return number_format((float)$amount, 0) . ' RWF';
}

/**
 * Format date for display.
 */
function formatDate($date, $format = 'D, d M Y') {
    if (!$date) return '—';
    return date($format, strtotime($date));
}

/**
 * Flash message — set once, shown once.
 */
function flashSet($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}
function flashGet() {
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}