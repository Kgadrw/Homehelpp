<?php
/**
 * Shared Apple-inspired modal stylesheet (load once).
 */
if (!defined('BASE_URL')) {
    return;
}
if (!empty($GLOBALS['__hh_modal_assets_included'])) {
    return;
}
$GLOBALS['__hh_modal_assets_included'] = true;
$hh_modal_css = rtrim(BASE_URL, '/') . '/assets/css/hh-modals.css';
?>
<link rel="stylesheet" href="<?= htmlspecialchars($hh_modal_css) ?>?v=11"/>
