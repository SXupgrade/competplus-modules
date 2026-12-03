<?php
/**
 * RGPD — the archers of the open competition who refuse the publication of their personal data
 * (same flag as Compet+), and Ianseo's PDF lists and results printed with them anonymised.
 * Right: Participants (read to see, write to change).
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/rgpd.php';

checkFullACL(AclParticipants, 'pEntries', AclReadOnly);

$PAGE_TITLE = 'RGPD : refus de publication';
$rgAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(RG_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $rgAsset('rgpd.css') . '">',
    '<script>window.RGPD = ' . json_encode([
        'api' => './api.php',
        'print' => './print.php',
        'token' => rg_csrf_token(),
        'version' => RG_VERSION,
    ], JSON_UNESCAPED_SLASHES) . ';</script>',
    '<script src="' . $rgAsset('rgpd.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="rg" id="rg-app"><p class="rg-muted">Chargement…</p></div>
<script>
setTimeout(function () {
  var el = document.getElementById('rg-app');
  if (el && el.innerHTML.indexOf('Chargement…') >= 0) {
    el.innerHTML = '<div class="rg-card" role="alert"><b>La page ne s’affiche pas.</b><p>Le script du module n’a pas pu se lancer (réseau, cache ou navigateur trop ancien). Rechargez la page.</p><button type="button" class="rg-btn" onclick="location.reload()">Recharger</button></div>';
  }
}, 15000);
</script>
<?php
include('Common/Templates/tail.php');
