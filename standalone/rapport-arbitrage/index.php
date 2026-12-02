<?php
/**
 * Rapport d'arbitrage — the FFTA referee report of the open competition, in Ianseo's final report
 * tables (see lib/rapport.php). Right: Ianseo's Competition › Final report (cFinalReport).
 */
define('RAR_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/rapport.php';

CheckTourSession(true);
checkFullACL(AclCompetition, 'cFinalReport', AclReadOnly);

$PAGE_TITLE = 'Rapport d’arbitrage';
$rarAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(RAR_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $rarAsset('rapport.css') . '">',
    '<script>window.RAR = ' . json_encode([
        'api' => './api.php',
        'export' => './export.php',
        'token' => rar_csrf_token(),
        'version' => RAR_VERSION,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';</script>',
    '<script src="' . $rarAsset('rapport.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="rar" id="rar-app"><p class="rar-muted">Chargement du rapport…</p></div>
<script>
setTimeout(function () {
  var el = document.getElementById('rar-app');
  if (el && el.innerHTML.indexOf('Chargement du rapport') >= 0) {
    el.innerHTML = '<div class="rar-card" role="alert"><b>Le rapport ne s’affiche pas.</b><p>Le script du module n’a pas pu se lancer (réseau, cache ou navigateur trop ancien). Rechargez la page.</p><button type="button" class="rar-btn" onclick="location.reload()">Recharger</button></div>';
  }
}, 15000);
</script>
<?php
include('Common/Templates/tail.php');
