<?php
/**
 * Smart planning — the competition programme as it will be printed, edited in place.
 * Right: Compétition ▸ Programmation (cSchedule).
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/planning.php';

checkFullACL(AclCompetition, 'cSchedule', AclReadOnly);

$PAGE_TITLE = 'Smart planning';
$spAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(SP_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $spAsset('planning.css') . '">',
    '<script>window.SMARTPLANNING = ' . json_encode([
        'api' => './api.php',
        'print' => './print.php',
        'token' => sp_csrf_token(),
        'root' => $CFG->ROOT_DIR,
        'version' => SP_VERSION,
    ], JSON_UNESCAPED_SLASHES) . ';</script>',
    '<script src="' . $spAsset('planning.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="sp" id="sp-app"><p class="sp-muted">Chargement…</p></div>
<script>
setTimeout(function () {
  var el = document.getElementById('sp-app');
  if (el && el.innerHTML.indexOf('Chargement…') >= 0) {
    el.innerHTML = '<div class="sp-card" role="alert"><b>La page ne s’affiche pas.</b><p>Le script du module n’a pas pu se lancer (réseau, cache ou navigateur trop ancien). Rechargez la page.</p><button type="button" class="sp-btn" onclick="location.reload()">Recharger</button></div>';
  }
}, 15000);
</script>
<?php
include('Common/Templates/tail.php');
