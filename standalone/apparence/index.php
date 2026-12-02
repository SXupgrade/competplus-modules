<?php
/**
 * Apparence — choose Ianseo's colours: presets (dark, …) or your own, for this computer (cookie) or
 * for the whole installation (Ianseo's Root right). See lib/theme.php.
 */
define('APP_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/theme.php';

if (empty($_SESSION['app_csrf'])) {
    $_SESSION['app_csrf'] = bin2hex(random_bytes(16));
}
$PAGE_TITLE = 'Apparence';
$appAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(APP_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $appAsset('apparence.css') . '">',
    '<script>window.APPAR = ' . json_encode(['api' => './api.php', 'token' => $_SESSION['app_csrf'], 'version' => APP_VERSION], JSON_UNESCAPED_SLASHES) . ';</script>',
    '<script src="' . $appAsset('apparence.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="app" id="app-root"><p>Chargement…</p></div>
<?php
include('Common/Templates/tail.php');
