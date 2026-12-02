<?php
/**
 * Synchro Compet+ — links this Ianseo competition to inscriptions.competplus.fr and
 * resultats.competplus.fr, runs the flows by hand or on a schedule, and prepares Quiver+.
 * Right: Ianseo's Competition (cData), read to see, read/write to change.
 */
define('CS_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/core.php';

CheckTourSession(true);
checkFullACL(AclCompetition, 'cData', AclReadOnly);

$PAGE_TITLE = 'Synchro Compet+';
$csAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(CS_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $csAsset('sync.css') . '">',
    '<script>window.CSYNC = ' . json_encode(['api' => './api.php', 'token' => cs_csrf_token(), 'version' => CS_VERSION], JSON_UNESCAPED_SLASHES) . ';</script>',
    '<script src="' . $csAsset('sync.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="cs" id="cs-app"><p class="cs-muted">Chargement de la synchronisation…</p></div>
<script>
setTimeout(function () {
  var el = document.getElementById('cs-app');
  if (el && el.innerHTML.indexOf('Chargement de la synchronisation') >= 0) {
    el.innerHTML = '<div class="cs-card" role="alert"><b>La synchronisation ne s’affiche pas.</b><p>Le script du module n’a pas pu se lancer (réseau, cache ou navigateur trop ancien). Rechargez la page.</p><button type="button" class="cs-btn" onclick="location.reload()">Recharger</button></div>';
  }
}, 15000);
</script>
<?php
include('Common/Templates/tail.php');
