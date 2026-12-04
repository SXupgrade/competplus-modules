<?php
/**
 * Planif finales — the finals on a field view: time slots × targets, phases dropped as blocks,
 * times and targets written into Ianseo. Right: Compétition ▸ Programmation (cSchedule).
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/planif.php';

checkFullACL(AclCompetition, 'cSchedule', AclReadOnly);

$PAGE_TITLE = 'Planif finales';
$pfAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(PF_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $pfAsset('planif.css') . '">',
    '<script>window.PLANIF = ' . json_encode([
        'api' => './api.php',
        'token' => pf_csrf_token(),
        'version' => PF_VERSION,
    ], JSON_UNESCAPED_SLASHES) . ';</script>',
    '<script src="' . $pfAsset('planif.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="pf" id="pf-app"><p class="pf-muted">Chargement…</p></div>
<script>
setTimeout(function () {
  var el = document.getElementById('pf-app');
  if (el && el.innerHTML.indexOf('Chargement…') >= 0) {
    el.innerHTML = '<div class="pf-card" role="alert"><b>La page ne s’affiche pas.</b><p>Le script du module n’a pas pu se lancer (réseau, cache ou navigateur trop ancien). Rechargez la page.</p><button type="button" class="pf-btn" onclick="location.reload()">Recharger</button></div>';
  }
}, 15000);
</script>
<?php
include('Common/Templates/tail.php');
