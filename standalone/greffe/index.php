<?php
/**
 * Greffe — page rendered inside Ianseo's shell. Rights: Ianseo's "Accreditation" feature
 * (read: see the desk and the report; read/write: take payments, welcome, change tariffs).
 */
define('GRF_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/greffe.php';

$grfLevel = (int)checkFullACL(AclAccreditation, 'acStandard', AclReadOnly);

$PAGE_TITLE = 'Greffe';
$grfAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(GRF_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $grfAsset('greffe.css') . '">',
    '<script>window.GRF = ' . json_encode([
        'api' => './api.php',
        'export' => './export.php',
        'token' => grf_csrf_token(),
        'canWrite' => $grfLevel >= AclReadWrite,
        'hasTournament' => grf_tour_id() > 0,
        'version' => GRF_VERSION,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';</script>',
    '<script src="' . $grfAsset('greffe.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="grf" id="grf-app"><p class="grf-muted">Chargement de la greffe…</p></div>
<?php
include('Common/Templates/tail.php');
