<?php
/**
 * Records — JSON actions. All GET (see competplus-store's note on
 * shared-hosting WAFs); imports are therefore sent in small batches.
 * Writes need Ianseo's module read/write right and the session token.
 */
define('REC_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/records.php';
require_once __DIR__ . '/lib/records-extra.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$level = (int)checkFullACL(AclModules, 'modGeneric', AclReadOnly);

function rec_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function rec_json_param(string $name): array
{
    $v = json_decode((string)($_GET[$name] ?? ''), true);
    return is_array($v) ? $v : [];
}
function rec_need_tour(int $tourId): void
{
    if (!$tourId) {
        rec_out(['ok' => false, 'message' => 'Ouvrez d’abord une compétition dans Ianseo.'], 400);
    }
}

$tourId = rec_tour_id();
$action = (string)($_GET['action'] ?? 'dashboard');
if ($action !== 'dashboard') {
    if ($level < AclReadWrite) {
        rec_out(['ok' => false, 'message' => 'Vous pouvez consulter les records, mais pas les modifier avec ce poste.'], 403);
    }
    if (!hash_equals(rec_csrf_token(), (string)($_GET['token'] ?? ''))) {
        rec_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
    }
}

try {
    switch ($action) {
        case 'dashboard':
            $d = rec_get_dashboard($tourId);
            $d['brokenDetailed'] = $tourId ? rec_broken_detailed($tourId) : [];
            rec_out(['ok' => true, 'data' => $d]);
        case 'saveArea':
            rec_out(['ok' => true, 'data' => rec_save_record_area(['areaCode' => $_GET['code'] ?? '', 'areaName' => $_GET['name'] ?? ''])]);
        case 'deleteArea':
            rec_out(['ok' => true, 'data' => rec_delete_record_area($tourId, ['areaCode' => $_GET['code'] ?? ''])]);
        case 'import':
            $rows = rec_json_param('rows');
            rec_out(['ok' => true, 'data' => rec_import_records(['targetTournament' => 0, 'areaCode' => $_GET['code'] ?? '', 'areaName' => $_GET['name'] ?? ($_GET['code'] ?? ''), 'rows' => $rows])]);
        case 'saveRecord':
            rec_out(['ok' => true, 'data' => rec_save_record($tourId, ['targetTournament' => 0, 'original' => rec_json_param('original'), 'record' => rec_json_param('record')])]);
        case 'deleteRecord':
            rec_out(['ok' => true, 'data' => rec_delete_record(rec_json_param('record'))]);
        case 'syncAreas':
            rec_need_tour($tourId);
            rec_out(['ok' => true, 'data' => rec_sync_tournament_record_areas($tourId, ['areaCodes' => rec_json_param('codes')])]);
        case 'checkBroken':
            rec_need_tour($tourId);
            rec_out(['ok' => true, 'data' => rec_check_broken_records($tourId)]);
        case 'promote':
            rec_need_tour($tourId);
            rec_out(['ok' => true, 'data' => rec_update_global_records_from_broken($tourId)]);
        default:
            rec_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
    }
} catch (Throwable $e) {
    rec_out(['ok' => false, 'message' => $e->getMessage()], 400);
}
