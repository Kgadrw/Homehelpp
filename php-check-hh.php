<?php
/**
 * Temporary diagnostics — delete after fixing mysqli.
 * Visit: https://homehelp.rw/php-check-hh.php
 */
header('Content-Type: text/plain; charset=utf-8');
echo "PHP: " . PHP_VERSION . "\n";
echo "SAPI: " . PHP_SAPI . "\n";
echo "extension_loaded(mysqli): " . (extension_loaded('mysqli') ? 'yes' : 'no') . "\n";
echo "extension_loaded(nd_mysqli): " . (extension_loaded('nd_mysqli') ? 'yes' : 'no') . "\n";
echo "extension_loaded(mysqlnd): " . (extension_loaded('mysqlnd') ? 'yes' : 'no') . "\n";
echo "class_exists(mysqli): " . (class_exists('mysqli', false) ? 'yes' : 'no') . "\n";
echo "function_exists(mysqli_report): " . (function_exists('mysqli_report') ? 'yes' : 'no') . "\n";
echo "\nLoaded extensions matching mysql:\n";
foreach (get_loaded_extensions() as $ext) {
    if (stripos($ext, 'mysql') !== false) {
        echo " - $ext\n";
    }
}
echo "\nini: extension_dir=" . ini_get('extension_dir') . "\n";
echo "ini: disable_functions=" . ini_get('disable_functions') . "\n";
