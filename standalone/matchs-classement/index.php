<?php
/**
 * Matchs de classement — one click creates the placement events of a bracket.
 * Right: Compétition ▸ Données (cData), as Ianseo's own event list.
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/classement.php';

checkFullACL(AclCompetition, 'cData', AclReadOnly);

$PAGE_TITLE = 'Matchs de classement';
$mcAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(MC_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $mcAsset('classement.css') . '">',
    '<script>window.MATCHSCLASSEMENT = ' . json_encode([
        'api' => './api.php',
        'token' => mc_csrf_token(),
        'root' => $CFG->ROOT_DIR,
        'version' => MC_VERSION,
    ], JSON_UNESCAPED_SLASHES) . ';</script>',
    '<script src="' . $mcAsset('classement.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="mc" id="mc-app"><p class="mc-muted">Chargement…</p></div>
<script>
setTimeout(function () {
  var el = document.getElementById('mc-app');
  if (el && el.innerHTML.indexOf('Chargement…') >= 0) {
    el.innerHTML = '<div class="mc-card" role="alert"><b>La page ne s’affiche pas.</b><p>Le script du module n’a pas pu se lancer (réseau, cache ou navigateur trop ancien). Rechargez la page.</p><button type="button" class="mc-btn" onclick="location.reload()">Recharger</button></div>';
  }
}, 15000);
</script>
<?php
include('Common/Templates/tail.php');
