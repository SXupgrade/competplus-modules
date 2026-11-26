<?php
// Offline test of the server-side proof check (php tests/run.php).
// fixtures.json holds real proofs produced by the browser (coin + list draw
// with accented labels), so it also pins JS/PHP canonical JSON parity.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('TOSS_DIR', dirname(__DIR__));
require dirname(__DIR__) . '/lib/toss.php';
$fail = 0; $n = 0;
$check = function (string $label, bool $ok) use (&$fail, &$n) { $n++; if (!$ok) { $fail++; } echo ($ok ? '  ok   ' : '  FAIL ') . $label . PHP_EOL; };
foreach (json_decode(file_get_contents(__DIR__ . '/fixtures.json'), true) as $p) {
    $check('valid proof: ' . $p['label'], toss_verify_proof($p) === '');
    $t = $p; $t['result'] = $p['mode'] === 'coin' ? ($p['result'] === 'HEADS' ? 'TAILS' : 'HEADS') : end($p['options']) . 'x';
    $check('changed result refused', toss_verify_proof($t) !== '');
    $t = $p; $t['seed'] = str_repeat('0', 64);
    $check('changed seed refused', toss_verify_proof($t) !== '');
    $t = $p; $t['label'] .= ' (modifié)';
    $check('changed label refused', toss_verify_proof($t) !== '');
}
echo PHP_EOL . ($n - $fail) . "/$n passed" . PHP_EOL;
exit($fail ? 1 : 0);
