<?php
/**
 * Contrôle des feuilles de marque — page rendered inside Ianseo's shell.
 */
define('CSC_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/scorecards.php';

$cscLevel = checkFullACL(AclQualification, '', AclReadOnly);

$PAGE_TITLE = 'Contrôle des feuilles de marque';
$cscAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(CSC_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$tourId = csc_tour_id();
$ctx = $tourId ? csc_context($tourId) : null;
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $cscAsset('scorecards.css') . '">',
    '<script>window.CSC = ' . json_encode([
        'api' => './api.php',
        'token' => csc_csrf_token(),
        'canWrite' => (int)$cscLevel >= AclReadWrite,
        'context' => $ctx,
        'sessions' => $tourId ? csc_sessions($tourId) : [],
        'version' => CSC_VERSION,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';</script>',
    '<script src="' . $cscAsset('scorecards.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="csc" id="csc-app"></div>
<?php
include('Common/Templates/tail.php');
