<?php
/**
 * Placement des poules — places teams (or archers) in the first level of a round robin from an
 * order chosen by the organizer instead of the qualification ranking.
 * Right: Ianseo's round robin right (AclRobin), read to see, read/write to place.
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/placement.php';

CheckTourSession(true);
checkFullACL(AclRobin, '', AclReadOnly);

$PAGE_TITLE = 'Placement des poules';
$rrpAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(RRP_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $rrpAsset('placement.css') . '">',
    '<script>window.RRPLACE = ' . json_encode([
        'api' => './api.php',
        'token' => rrp_csrf_token(),
        'version' => RRP_VERSION,
        'event' => (string)($_GET['event'] ?? ''),
        'team' => (int)($_GET['team'] ?? 1),
        'robin' => $CFG->ROOT_DIR . 'Modules/RoundRobin/',
    ], JSON_UNESCAPED_SLASHES) . ';</script>',
    '<script src="' . $rrpAsset('placement.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="rrp" id="rrp-app"><p class="rrp-muted">Chargement des poules…</p></div>
<script>
setTimeout(function () {
  var el = document.getElementById('rrp-app');
  if (el && el.innerHTML.indexOf('Chargement des poules') >= 0) {
    el.innerHTML = '<div class="rrp-card" role="alert"><b>Le placement ne s’affiche pas.</b><p>Le script du module n’a pas pu se lancer (réseau, cache ou navigateur trop ancien). Rechargez la page.</p><button type="button" class="rrp-btn" onclick="location.reload()">Recharger</button></div>';
  }
}, 15000);
</script>
<?php
include('Common/Templates/tail.php');
