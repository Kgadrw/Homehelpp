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

$__hh_host = $_SERVER['HTTP_HOST'] ?? '';
$__hh_local = in_array($__hh_host, ['localhost', '127.0.0.1', 'localhost:8000', '127.0.0.1:8000'], true)
    || str_starts_with($__hh_host, 'localhost:')
    || str_starts_with($__hh_host, '127.0.0.1:');

$hh_db_fail = static function (string $detail) use ($__hh_local, $port): void {
    error_log('DB Connection failed: ' . $detail . ' @ ' . DB_HOST . ':' . (int)$port);
    // Local/dev: allow landing UI without MySQL
    if ($__hh_local) {
        $GLOBALS['conn'] = null;
        if (!defined('HH_DB_OK')) {
            define('HH_DB_OK', false);
        }
        return;
    }
    http_response_code(500);
    die('<p style="font-family:sans-serif;text-align:center;padding:40px;">
        Database is not reachable on ' . htmlspecialchars(DB_HOST) . ':' . (int)$port . '.<br>
        Check <code>.env</code> DB_* values (or cPanel MySQL credentials), then refresh.
    </p>');
};

$mysqli_ok = extension_loaded('mysqli')
    || extension_loaded('nd_mysqli')
    || class_exists('mysqli', false);

if ($mysqli_ok) {
    if (function_exists('mysqli_report')) {
        mysqli_report(MYSQLI_REPORT_OFF);
    }
    $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, (int)$port);
    if ($conn->connect_error) {
        $err = $conn->connect_error;
        $conn = null;
        $hh_db_fail($err);
        if (!defined('HH_DB_OK')) {
            define('HH_DB_OK', false);
        }
    } else {
        $conn->set_charset('utf8mb4');
        if (!defined('HH_DB_OK')) {
            define('HH_DB_OK', true);
        }
    }
} else {
    // CloudLinux often exposes MySQL via PDO (nd_pdo_mysql) when mysqli is broken.
    $pdo_drivers = class_exists('PDO') ? PDO::getAvailableDrivers() : [];
    $pdo_mysql = in_array('mysql', $pdo_drivers, true);

    if (!$pdo_mysql) {
        error_log('HomeHelp: neither mysqli nor PDO mysql available (PHP ' . PHP_VERSION . ')');
        http_response_code(500);
        $php = htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8');
        $drivers = htmlspecialchars(implode(', ', $pdo_drivers) ?: '(none)', ENT_QUOTES, 'UTF-8');
        $ini = htmlspecialchars((string)php_ini_loaded_file(), ENT_QUOTES, 'UTF-8');
        $ext_dir = htmlspecialchars((string)ini_get('extension_dir'), ENT_QUOTES, 'UTF-8');
        $mysql_exts = [];
        foreach (get_loaded_extensions() as $ext) {
            if (stripos($ext, 'mysql') !== false || strcasecmp($ext, 'pdo') === 0) {
                $mysql_exts[] = $ext;
            }
        }
        $mysql_list = htmlspecialchars($mysql_exts ? implode(', ', $mysql_exts) : '(none)', ENT_QUOTES, 'UTF-8');
        die('<p style="font-family:sans-serif;text-align:center;padding:40px;max-width:640px;margin:40px auto;line-height:1.5;">
            PHP <strong>' . $php . '</strong> has no MySQL driver (mysqli / PDO).<br>
            PDO drivers: <code>' . $drivers . '</code><br>
            Loaded mysql/pdo: <code>' . $mysql_list . '</code><br>
            php.ini: <code>' . $ini . '</code><br>
            extension_dir: <code>' . $ext_dir . '</code><br><br>
            In cPanel → <strong>Select PHP Version</strong> → set <strong>8.2</strong> (or 8.1) as current.<br>
            Enable <code>mysqlnd</code>, <code>nd_mysqli</code>, <code>nd_pdo_mysql</code>, <code>pdo</code> → Save.<br>
            Do <strong>not</strong> pin <code>AddHandler alt-php80</code> in <code>.htaccess</code> — that bypasses extensions.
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
        if (!defined('HH_DB_OK')) {
            define('HH_DB_OK', true);
        }
    } catch (Throwable $e) {
        $conn = null;
        $hh_db_fail($e->getMessage());
        if (!defined('HH_DB_OK')) {
            define('HH_DB_OK', false);
        }
    }
}

if (!defined('HH_DB_OK')) {
    define('HH_DB_OK', $conn !== null);
}
