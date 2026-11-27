<?php
/**
 * Contrôle des feuilles — JSON actions (GET, see competplus-store's note on
 * shared-hosting WAFs): list, set. Writes need Ianseo's qualification
 * read/write right and the session token.
 */
define('CSC_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/scorecards.php';
@include_once 'Common/Lib/ArrTargets.inc.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$level = (int)checkFullACL(AclQualification, '', AclReadOnly);

function csc_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$tourId = csc_tour_id();
if (!$tourId) {
    csc_out(['ok' => false, 'message' => 'Ouvrez d’abord une compétition dans Ianseo.'], 400);
}
$action = (string)($_GET['action'] ?? 'list');
try {
    switch ($action) {
        case 'list':
            csc_out(['ok' => true, 'items' => csc_list($tourId, max(1, (int)($_GET['session'] ?? 1)))]);
        case 'set':
            if ($level < AclReadWrite) {
                csc_out(['ok' => false, 'message' => 'Vous pouvez consulter les feuilles, mais pas les valider.'], 403);
            }
            if (!hash_equals(csc_csrf_token(), (string)($_GET['token'] ?? ''))) {
                csc_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
            }
            $item = csc_set($tourId, (int)($_GET['id'] ?? 0), (string)($_GET['part'] ?? ''), ($_GET['checked'] ?? '') === '1');
            csc_out(['ok' => true, 'item' => $item]);
        default:
            csc_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
    }
} catch (Throwable $e) {
    csc_out(['ok' => false, 'message' => $e->getMessage()], 400);
}
