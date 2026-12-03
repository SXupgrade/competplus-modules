<?php
/**
 * Archers étrangers — archers without an FFTA licence written into the lookup table of their own
 * country, so that Ianseo fills their sheet and the FFTA export keeps every one of them.
 * Works without an open competition (the tables are shared); with one, also lists its archers
 * with a generic licence. Right: Participants (read to see, write to change).
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/etrangers.php';

checkFullACL(AclParticipants, 'pEntries', AclReadOnly);

$PAGE_TITLE = 'Archers étrangers';
$aeAsset = function (string $f): string {
    return './assets/' . $f . '?v=' . rawurlencode(AE_VERSION . '-' . (string)@filemtime(__DIR__ . '/assets/' . $f));
};
$JS_SCRIPT = [
    '<link rel="stylesheet" href="' . $aeAsset('etrangers.css') . '">',
    '<script>window.ETRANGERS = ' . json_encode([
        'api' => './api.php',
        'token' => ae_csrf_token(),
        'version' => AE_VERSION,
        'root' => $CFG->ROOT_DIR,
    ], JSON_UNESCAPED_SLASHES) . ';</script>',
    '<script src="' . $aeAsset('etrangers.js') . '" defer></script>',
];
include('Common/Templates/head.php');
?>
<div class="ae" id="ae-app"><p class="ae-muted">Chargement…</p></div>
<script>
setTimeout(function () {
  var el = document.getElementById('ae-app');
  if (el && el.innerHTML.indexOf('Chargement…') >= 0) {
    el.innerHTML = '<div class="ae-card" role="alert"><b>La page ne s’affiche pas.</b><p>Le script du module n’a pas pu se lancer (réseau, cache ou navigateur trop ancien). Rechargez la page.</p><button type="button" class="ae-btn" onclick="location.reload()">Recharger</button></div>';
  }
}, 15000);
</script>
<?php
include('Common/Templates/tail.php');
