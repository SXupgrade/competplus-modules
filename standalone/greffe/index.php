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
<script>
// Safety net if assets/greffe.js never starts (not downloaded, or too old a browser): say so.
setTimeout(function () {
  var el = document.getElementById('grf-app');
  if (el && el.innerHTML.indexOf('Chargement de la greffe') >= 0) {
    el.innerHTML = '<div class="grf-card" role="alert"><b>La greffe ne démarre pas.</b><p>Le script du module n’a pas pu se lancer : fichier non téléchargé (réseau, cache) ou navigateur trop ancien. Rechargez la page ; si cela persiste, mettez à jour le navigateur.</p><p class="grf-muted" style="font-size:12px">' + navigator.userAgent.replace(/</g, '&lt;') + '</p><button type="button" class="grf-btn" onclick="location.reload()">Recharger</button></div>';
  }
}, 15000);
</script>
<?php
include('Common/Templates/tail.php');
