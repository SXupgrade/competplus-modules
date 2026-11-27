<?php
/**
 * eArchery — leaderboards (GET, see competplus-store's note on shared-hosting WAFs).
 */
define('EAR_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/earchery.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
checkFullACL(AclModules, 'modGeneric', AclReadOnly);

function ear_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$level = (string)($_GET['level'] ?? 'debutant');
if (!in_array($level, EAR_LEVELS, true)) {
    ear_out(['ok' => false, 'message' => 'Niveau inconnu.'], 400);
}
try {
    switch ((string)($_GET['action'] ?? 'board')) {
        case 'board':
            ear_out(['ok' => true, 'items' => ear_board($level)]);
        case 'save':
            if (!hash_equals(ear_csrf_token(), (string)($_GET['token'] ?? ''))) {
                ear_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
            }
            $r = ear_save($level, (string)($_GET['name'] ?? ''), (int)($_GET['score'] ?? -1), (int)($_GET['tens'] ?? -1), (int)($_GET['xs'] ?? -1),
                !empty($_SESSION['TourName']) ? (string)$_SESSION['TourName'] : '');
            ear_out(['ok' => true] + $r);
        default:
            ear_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
    }
} catch (Throwable $e) {
    ear_out(['ok' => false, 'message' => $e->getMessage()], 400);
}
