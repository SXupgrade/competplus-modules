<?php
/**
 * Score finales — the finals on a field view: one time slot at a time, each match at its targets,
 * scored end by end. Rights: phases finales individuelles or par équipes.
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/score.php';

if ((int)checkFullACL(AclIndividuals, '', AclReadOnly, false) < AclReadOnly) {
    checkFullACL(AclTeams, '', AclReadOnly);
}

$PAGE_TITLE = 'Score finales';
$sfAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(SF_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $sfAsset('score.css') . '">',
    '<script>window.SCOREF = ' . json_encode([
        'api' => './api.php',
        'token' => sf_csrf_token(),
        'version' => SF_VERSION,
    ], JSON_UNESCAPED_SLASHES) . ';</script>',
    '<script src="' . $sfAsset('score.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="sf" id="sf-app"><p class="sf-muted">Chargement…</p></div>
<script>
setTimeout(function () {
  var el = document.getElementById('sf-app');
  if (el && el.innerHTML.indexOf('Chargement…') >= 0) {
    el.innerHTML = '<div class="sf-card" role="alert"><b>La page ne s’affiche pas.</b><p>Le script du module n’a pas pu se lancer (réseau, cache ou navigateur trop ancien). Rechargez la page.</p><button type="button" class="sf-btn" onclick="location.reload()">Recharger</button></div>';
  }
}, 15000);
</script>
<?php
include('Common/Templates/tail.php');
