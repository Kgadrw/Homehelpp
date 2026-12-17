<?php
/**
 * Public chatbot API — send + fetch thread messages.
 * POST action=send  {csrf_token,name,email,message}
 * GET  action=history&email=
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function hh_chat_schema(mysqli $conn): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $table = $conn->query("SHOW TABLES LIKE 'contact_messages'");
    if (!$table || $table->num_rows === 0) return;
    $cols = [];
    $res = $conn->query("SHOW COLUMNS FROM contact_messages");
    if ($res) {
        while ($row = $res->fetch_assoc()) $cols[strtolower($row['Field'])] = true;
    }
    if (empty($cols['direction'])) {
        @$conn->query("ALTER TABLE contact_messages ADD COLUMN direction ENUM('in','out') NOT NULL DEFAULT 'in' AFTER message");
    }
    if (empty($cols['admin_id'])) {
        @$conn->query("ALTER TABLE contact_messages ADD COLUMN admin_id INT NULL DEFAULT NULL AFTER direction");
    }
}

function hh_json($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

if (!$conn instanceof mysqli) {
    hh_json(['ok' => false, 'error' => 'Chat is temporarily unavailable.'], 503);
}

hh_chat_schema($conn);

$action = $_GET['action'] ?? $_POST['action'] ?? '';

if ($action === 'history' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $email = strtolower(trim((string)($_GET['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        hh_json(['ok' => true, 'messages' => []]);
    }
    $stmt = $conn->prepare("
        SELECT id, message, direction, created_at
        FROM contact_messages
        WHERE email = ? AND topic = 'Chatbot'
        ORDER BY created_at ASC, id ASC
        LIMIT 80
    ");
    if (!$stmt) hh_json(['ok' => true, 'messages' => []]);
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $out = [];
    foreach ($rows as $r) {
        $dir = (($r['direction'] ?? 'in') === 'out') ? 'bot' : 'user';
        $out[] = [
            'id' => (int)$r['id'],
            'text' => (string)$r['message'],
            'from' => $dir,
            'at' => $r['created_at'],
        ];
    }
    hh_json(['ok' => true, 'messages' => $out]);
}

if ($action === 'send' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$token)) {
        hh_json(['ok' => false, 'error' => 'Session expired. Refresh and try again.'], 403);
    }

    $name    = trim(strip_tags((string)($_POST['name'] ?? '')));
    $email   = strtolower(trim((string)($_POST['email'] ?? '')));
    $message = trim(strip_tags((string)($_POST['message'] ?? '')));
    $ip      = $_SERVER['REMOTE_ADDR'] ?? '';

    if ($name === '' || strlen($name) < 2) {
        hh_json(['ok' => false, 'error' => 'Please enter your name.']);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        hh_json(['ok' => false, 'error' => 'Please enter a valid email.']);
    }
    if (strlen($message) < 2) {
        hh_json(['ok' => false, 'error' => 'Please type a message.']);
    }
    if (strlen($message) > 2000) {
        hh_json(['ok' => false, 'error' => 'Message is too long.']);
    }

    $limit = $conn->prepare("
        SELECT COUNT(*) FROM contact_messages
        WHERE ip_address = ? AND topic = 'Chatbot' AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
          AND (direction = 'in' OR direction IS NULL OR direction = '')
    ");
    if ($limit) {
        $limit->bind_param('s', $ip);
        $limit->execute();
        $count = (int)$limit->get_result()->fetch_row()[0];
        if ($count >= 12) {
            hh_json(['ok' => false, 'error' => 'Too many messages. Please try again later.']);
        }
    }

    $parts = preg_split('/\s+/', $name, 2);
    $first = $parts[0] ?? $name;
    $last  = $parts[1] ?? '';
    $topic = 'Chatbot';
    $direction = 'in';
    $is_read = 0;
    $admin_id = null;

    $stmt = $conn->prepare("
        INSERT INTO contact_messages (first_name, last_name, email, topic, message, direction, admin_id, ip_address, is_read)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if (!$stmt) {
        hh_json(['ok' => false, 'error' => 'Could not send. Please try again.'], 500);
    }
    $stmt->bind_param('ssssssisi', $first, $last, $email, $topic, $message, $direction, $admin_id, $ip, $is_read);
    if (!$stmt->execute()) {
        hh_json(['ok' => false, 'error' => 'Could not send. Please try again.'], 500);
    }

    // Soft notify admin if helper exists
    if (function_exists('logNotification')) {
        $admin = @$conn->query("SELECT id FROM users WHERE role='admin' AND status='active' ORDER BY id ASC LIMIT 1");
        $row = $admin ? $admin->fetch_assoc() : null;
        if ($row) {
            @logNotification((int)$row['id'], 'chatbot_message', "Chat from {$name}: " . mb_substr($message, 0, 80));
        }
    }

    hh_json([
        'ok' => true,
        'reply' => 'Thanks, your message was sent. Our team usually replies within a few hours by chat and email.',
        'id' => (int)$conn->insert_id,
    ]);
}

hh_json(['ok' => false, 'error' => 'Invalid request.'], 400);
