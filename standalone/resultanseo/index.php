<?php
/**
 * Result'Anseo — the desk of the old French results software, over Ianseo: a left menu (Pré-compétition,
 * Compétition, Post-compétition, Outils), large tiles, dense tables and its keyboard shortcuts.
 * Everything it enters is written in Ianseo (see lib/resultanseo.php). Each write checks the matching
 * Ianseo right; opening the page needs read access to the participants.
 */
define('RA_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/resultanseo.php';

if (ra_tour_id()) {
    checkFullACL(AclParticipants, 'pEntries', AclReadOnly);
}

$PAGE_TITLE = 'Result’Anseo';
$raAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(RA_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $raAsset('resultanseo.css') . '">',
    '<script>window.RA = ' . json_encode([
        'api' => './api.php',
        'export' => './export.php',
        'root' => $CFG->ROOT_DIR,
        'token' => ra_csrf_token(),
        'hasTournament' => ra_tour_id() > 0,
        'version' => RA_VERSION,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';</script>',
    '<script src="' . $raAsset('resultanseo.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="ra" id="ra-app"><p class="ra-muted">Chargement de Result’Anseo…</p></div>
<script>
// Safety net if assets/resultanseo.js never starts (not downloaded, or too old a browser): say so.
setTimeout(function () {
  var el = document.getElementById('ra-app');
  if (el && el.innerHTML.indexOf('Chargement de Result') >= 0) {
    el.innerHTML = '<div class="ra-card" role="alert"><b>Result’Anseo ne démarre pas.</b><p>Le script du module n’a pas pu se lancer : fichier non téléchargé (réseau, cache) ou navigateur trop ancien. Rechargez la page ; si cela persiste, mettez à jour le navigateur.</p><button type="button" class="ra-btn" onclick="location.reload()">Recharger</button></div>';
  }
}, 15000);
</script>
<?php
include('Common/Templates/tail.php');
