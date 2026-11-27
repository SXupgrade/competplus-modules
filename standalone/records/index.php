<?php
/**
 * Records — page rendered inside Ianseo's shell.
 */
define('REC_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/records.php';
require_once __DIR__ . '/lib/records-extra.php';

$recLevel = checkFullACL(AclModules, 'modGeneric', AclReadOnly);

$PAGE_TITLE = 'Records';
$recAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(REC_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$tourId = rec_tour_id();
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $recAsset('records.css') . '">',
    '<script>window.REC = ' . json_encode([
        'api' => './api.php',
        'token' => rec_csrf_token(),
        'canWrite' => (int)$recLevel >= AclReadWrite,
        'tournament' => $tourId ? rec_get_tournament($tourId) : null,
        'version' => REC_VERSION,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';</script>',
    '<script src="' . $recAsset('records.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="rec" id="rec-app"></div>
<?php
include('Common/Templates/tail.php');
