<?php
/**
 * Tirage au sort — page rendered inside Ianseo's shell.
 */
define('TOSS_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/toss.php';

checkFullACL(AclModules, 'modGeneric', AclReadOnly);

$PAGE_TITLE = 'Tirage au sort';
$tossAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(TOSS_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$tourId = toss_tournament_id();
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $tossAsset('toss.css') . '">',
    '<script>window.TOSS = ' . json_encode([
        'api' => './api.php',
        'token' => toss_csrf_token(),
        'tournament' => $tourId,
        'tournamentName' => $tourId && !empty($_SESSION['TourName']) ? (string)$_SESSION['TourName'] : '',
        'version' => TOSS_VERSION,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';</script>',
    '<script src="' . $tossAsset('toss.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="toss" id="toss-app"></div>
<?php
include('Common/Templates/tail.php');
