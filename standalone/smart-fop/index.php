<?php
/**
 * Smart FOP — the field of play as it will be printed, edited in place.
 * Right: Compétition ▸ Programmation (cSchedule).
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/fop.php';

checkFullACL(AclCompetition, 'cSchedule', AclReadOnly);

$PAGE_TITLE = 'Smart FOP';
$fpAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(FP_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $fpAsset('fop.css') . '">',
    '<script>window.SMARTFOP = ' . json_encode([
        'api' => './api.php',
        'print' => './print.php',
        'token' => fp_csrf_token(),
        'root' => $CFG->ROOT_DIR,
        'version' => FP_VERSION,
    ], JSON_UNESCAPED_SLASHES) . ';</script>',
    '<script src="' . $fpAsset('fop.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="fp" id="fp-app"><p class="fp-muted">Chargement…</p></div>
<script>
setTimeout(function () {
  var el = document.getElementById('fp-app');
  if (el && el.innerHTML.indexOf('Chargement…') >= 0) {
    el.innerHTML = '<div class="fp-card" role="alert"><b>La page ne s’affiche pas.</b><p>Le script du module n’a pas pu se lancer (réseau, cache ou navigateur trop ancien). Rechargez la page.</p><button type="button" class="fp-btn" onclick="location.reload()">Recharger</button></div>';
  }
}, 15000);
</script>
<?php
include('Common/Templates/tail.php');
