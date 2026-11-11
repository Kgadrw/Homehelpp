<?php
// ============================================================
//  Home Help — Database Connection
//  File: config/db.php
//  Prefers mysqli; falls back to PDO (nd_pdo_mysql) on CloudLinux.
//  HomeHelp Ltd · Rwanda 🇷🇼
// ============================================================

require_once __DIR__ . '/env.php';

if (!defined('DB_HOST')) define('DB_HOST', hh_env('DB_HOST', 'localhost'));
if (!defined('DB_PORT')) define('DB_PORT', (int)hh_env('DB_PORT', '3306'));
if (!defined('DB_USER')) define('DB_USER', hh_env('DB_USER', 'homehelp_user_help'));
if (!defined('DB_PASS')) define('DB_PASS', hh_env('DB_PASS', ''));
if (!defined('DB_NAME')) define('DB_NAME', hh_env('DB_NAME', 'homehelp_dhomehelpb'));

if (!defined('MYSQLI_ASSOC')) {
    define('MYSQLI_ASSOC', 1);
}

$port = DB_PORT > 0 ? DB_PORT : 3306;
$conn = null;

$mysqli_ok = extension_loaded('mysqli')
    || extension_loaded('nd_mysqli')
    || class_exists('mysqli', false);

if ($mysqli_ok) {
    if (function_exists('mysqli_report')) {
        mysqli_report(MYSQLI_REPORT_OFF);
    }
    $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, (int)$port);
    if ($conn->connect_error) {
        error_log('DB Connection failed (mysqli): ' . $conn->connect_error . ' @ ' . DB_HOST . ':' . (int)$port);
        http_response_code(500);
        die('<p style="font-family:sans-serif;text-align:center;padding:40px;">
            Database is not reachable on ' . htmlspecialchars(DB_HOST) . ':' . (int)$port . '.<br>
            Check <code>.env</code> DB_* values (or cPanel MySQL credentials), then refresh.
        </p>');
    }
    $conn->set_charset('utf8mb4');
} else {
    // CloudLinux often exposes MySQL via PDO (nd_pdo_mysql) when mysqli is broken.
    $pdo_drivers = class_exists('PDO') ? PDO::getAvailableDrivers() : [];
    $pdo_mysql = in_array('mysql', $pdo_drivers, true);

    if (!$pdo_mysql) {
        error_log('HomeHelp: neither mysqli nor PDO mysql available (PHP ' . PHP_VERSION . ')');
        http_response_code(500);
        $php = htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8');
        $drivers = htmlspecialchars(implode(', ', $pdo_drivers) ?: '(none)', ENT_QUOTES, 'UTF-8');
        die('<p style="font-family:sans-serif;text-align:center;padding:40px;max-width:560px;margin:40px auto;line-height:1.5;">
            PHP <strong>' . $php . '</strong> has no MySQL driver (mysqli / PDO).<br>
            PDO drivers: <code>' . $drivers . '</code><br><br>
            In cPanel → <strong>Select PHP Version</strong> → Extensions, enable
            <code>nd_mysqli</code> <em>or</em> <code>nd_pdo_mysql</code> (+ <code>mysqlnd</code>), Save, refresh.
        </p>');
    }

    require_once __DIR__ . '/pdo-mysqli-compat.php';
    try {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . (int)$port . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $conn = new HhPdoMysqli($pdo);
    } catch (Throwable $e) {
        error_log('DB Connection failed (PDO): ' . $e->getMessage() . ' @ ' . DB_HOST . ':' . (int)$port);
        http_response_code(500);
        die('<p style="font-family:sans-serif;text-align:center;padding:40px;">
            Database is not reachable on ' . htmlspecialchars(DB_HOST) . ':' . (int)$port . '.<br>
            Check <code>.env</code> DB_* values (or cPanel MySQL credentials), then refresh.
        </p>');
    }
}
