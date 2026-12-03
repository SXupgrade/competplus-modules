<?php
/**
 * Équipes — team events (club / club 2 / club 3 teams), the teams Ianseo sees in them, archers put
 * in or out of a team, second shoots, printouts. Right: Participants (read to see).
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/teams.php';

CheckTourSession(true);
checkFullACL(AclParticipants, 'pEntries', AclReadOnly);

$PAGE_TITLE = 'Équipes';
$eqAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(EQ_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $eqAsset('equipes.css') . '">',
    '<script>window.EQUIPES = ' . json_encode([
        'api' => './api.php',
        'export' => './export.php',
        'token' => eq_csrf_token(),
        'version' => EQ_VERSION,
        'event' => (string)($_GET['event'] ?? ''),
    ], JSON_UNESCAPED_SLASHES) . ';</script>',
    '<script src="' . $eqAsset('equipes.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="eq" id="eq-app"><p class="eq-muted">Chargement des équipes…</p></div>
<script>
setTimeout(function () {
  var el = document.getElementById('eq-app');
  if (el && el.innerHTML.indexOf('Chargement des équipes') >= 0) {
    el.innerHTML = '<div class="eq-card" role="alert"><b>Les équipes ne s’affichent pas.</b><p>Le script du module n’a pas pu se lancer (réseau, cache ou navigateur trop ancien). Rechargez la page.</p><button type="button" class="eq-btn" onclick="location.reload()">Recharger</button></div>';
  }
}, 15000);
</script>
<?php
include('Common/Templates/tail.php');
