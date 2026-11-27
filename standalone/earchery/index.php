<?php
/**
 * eArchery — the game, rendered inside Ianseo's shell.
 */
define('EAR_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/earchery.php';

checkFullACL(AclModules, 'modGeneric', AclReadOnly);

$PAGE_TITLE = 'eArchery';
$earAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(EAR_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $earAsset('earchery.css') . '">',
    '<script>window.EAR = ' . json_encode([
        'api' => './api.php',
        'token' => ear_csrf_token(),
        'where' => !empty($_SESSION['TourName']) ? (string)$_SESSION['TourName'] : '',
        'version' => EAR_VERSION,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';</script>',
    '<script src="' . $earAsset('earchery.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="ear" id="ear-app"></div>
<?php
include('Common/Templates/tail.php');
