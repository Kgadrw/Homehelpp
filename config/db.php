<?php
// ============================================================
//  Home Help — Database Connection
//  File: config/db.php
//  DevGuide §1.3 — using mysqli as specified
//  HomeHelp Ltd · Rwanda 🇷🇼
// ============================================================

require_once __DIR__ . '/env.php';

// Production/cPanel defaults. Override in project-root .env for local
// portable MariaDB (e.g. DB_HOST=127.0.0.1, DB_PORT=3307).
if (!defined('DB_HOST')) define('DB_HOST', hh_env('DB_HOST', 'localhost'));
if (!defined('DB_PORT')) define('DB_PORT', (int)hh_env('DB_PORT', '3306'));
if (!defined('DB_USER')) define('DB_USER', hh_env('DB_USER', 'homehelp_user_help'));
if (!defined('DB_PASS')) define('DB_PASS', hh_env('DB_PASS', ''));
if (!defined('DB_NAME')) define('DB_NAME', hh_env('DB_NAME', 'homehelp_dhomehelpb'));

$mysqli_ok = extension_loaded('mysqli')
    || extension_loaded('nd_mysqli')
    || class_exists('mysqli', false);

if (!$mysqli_ok) {
    error_log('HomeHelp: PHP mysqli/nd_mysqli not loaded (PHP ' . PHP_VERSION . ')');
    http_response_code(500);
    $php = htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8');
    die('<p style="font-family:sans-serif;text-align:center;padding:40px;max-width:560px;margin:40px auto;line-height:1.5;">
        PHP <strong>' . $php . '</strong> does not have MySQL loaded for this site.<br><br>
        In cPanel → <strong>Select PHP Version</strong> → Extensions:<br>
        1. Uncheck <code>mysqli</code><br>
        2. Check <code>nd_mysqli</code> (and keep <code>mysqlnd</code>)<br>
        3. Click <strong>Save</strong> at the top, then refresh this page.
    </p>');
}

if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}

$port = DB_PORT > 0 ? DB_PORT : ini_get('mysqli.default_port');
$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, (int)$port);

if ($conn->connect_error) {
    error_log('DB Connection failed: ' . $conn->connect_error . ' @ ' . DB_HOST . ':' . (int)$port);
    http_response_code(500);
    die('<p style="font-family:sans-serif;text-align:center;padding:40px;">
        Database is not reachable on ' . htmlspecialchars(DB_HOST) . ':' . (int)$port . '.<br>
        Check <code>.env</code> DB_* values (or cPanel MySQL credentials), then refresh.
    </p>');
}

$conn->set_charset('utf8mb4');
