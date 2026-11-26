<?php
/**
 * Tirage au sort — JSON actions (GET, see competplus-store's note on
 * shared-hosting WAFs): history, save (verified proof), clear.
 */
define('TOSS_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/toss.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
checkFullACL(AclModules, 'modGeneric', AclReadOnly);

function toss_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$action = (string)($_GET['action'] ?? 'history');
$tourId = toss_tournament_id();
if ($action !== 'history' && !hash_equals(toss_csrf_token(), (string)($_GET['token'] ?? ''))) {
    toss_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
}

switch ($action) {
    case 'history':
        toss_out(['ok' => true, 'items' => toss_history($tourId)]);
    case 'save':
        $proof = json_decode((string)($_GET['proof'] ?? ''), true);
        if (!is_array($proof)) {
            toss_out(['ok' => false, 'message' => 'Preuve illisible.'], 400);
        }
        $reason = toss_verify_proof($proof);
        if ($reason !== '') {
            toss_out(['ok' => false, 'message' => 'Preuve refusée par le serveur : ' . $reason], 400);
        }
        $items = toss_history($tourId);
        foreach ($items as $it) {
            if (($it['id'] ?? '') === ($proof['id'] ?? null)) {
                toss_out(['ok' => true, 'items' => $items]);
            }
        }
        array_unshift($items, $proof);
        toss_history_put($tourId, $items);
        toss_out(['ok' => true, 'items' => toss_history($tourId)]);
    case 'verify':
        $proof = json_decode((string)($_GET['proof'] ?? ''), true);
        $reason = is_array($proof) ? toss_verify_proof($proof) : 'Preuve illisible.';
        toss_out(['ok' => $reason === '', 'message' => $reason]);
    case 'clear':
        toss_history_put($tourId, []);
        toss_out(['ok' => true, 'items' => []]);
    default:
        toss_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
}
