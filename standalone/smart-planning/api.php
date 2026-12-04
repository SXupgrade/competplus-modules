<?php
/**
 * Smart planning — JSON actions. "state" reads; "free" / "freedel" / "session" write (POST, with
 * the session token, the change as base64url JSON "p") and answer with the new state.
 * Right: Compétition ▸ Programmation (cSchedule), as Ianseo's own page; writing needs read-write
 * and an unlocked competition.
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/planning.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function sp_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$tid = sp_tour_id();
$acl = (int)checkFullACL(AclCompetition, 'cSchedule', AclReadOnly, false);
if ($acl < AclReadOnly) {
    sp_out(['ok' => false, 'message' => 'Votre compte Ianseo n’a pas accès à la programmation.'], 403);
}
$canWrite = $acl >= AclReadWrite;
$locked = $tid && function_exists('IsBlocked') && defined('BIT_BLOCK_TOURDATA') && IsBlocked(BIT_BLOCK_TOURDATA);
$action = (string)($_POST['action'] ?? $_GET['action'] ?? 'state');

try {
    if (!$tid) {
        sp_out(['ok' => true, 'tournament' => null, 'version' => SP_VERSION]);
    }
    $saved = '';
    if ($action !== 'state') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            sp_out(['ok' => false, 'message' => 'Méthode non permise.'], 405);
        }
        if (!$canWrite) {
            sp_out(['ok' => false, 'message' => 'Lecture seule : droit « Programmation » nécessaire.'], 403);
        }
        if ($locked) {
            sp_out(['ok' => false, 'message' => 'Compétition verrouillée dans Ianseo.'], 409);
        }
        if (!hash_equals(sp_csrf_token(), (string)($_POST['token'] ?? ''))) {
            sp_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
        }
        $raw = base64_decode(strtr((string)($_POST['p'] ?? ''), '-_', '+/'), true);
        $p = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($p)) {
            throw new InvalidArgumentException('Données illisibles.');
        }
        switch ($action) {
            case 'free':
                $saved = 'Z:' . sp_free_save($tid, $p);
                break;
            case 'freedel':
                sp_free_delete($tid, (string)($p['uid'] ?? ''));
                break;
            case 'session':
                sp_session_save($tid, $p);
                $saved = ($p['type'] ?? '') . ':' . (int)($p['session'] ?? 0) . ':' . (int)($p['distance'] ?? 0) . (!empty($p['warm']) ? ':W' : '');
                break;
            default:
                sp_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
        }
    }
    $cards = sp_program($tid);
    sp_out([
        'ok' => true,
        'saved' => $saved,
        'tournament' => sp_tournament($tid),
        'days' => sp_days($tid, $cards),
        'cards' => $cards,
        'unscheduled' => sp_unscheduled($tid),
        'canWrite' => $canWrite && !$locked,
        'locked' => (bool)$locked,
        'planif' => is_dir(dirname(__DIR__) . '/planif-finales'),
        'version' => SP_VERSION,
    ]);
} catch (InvalidArgumentException $e) {
    sp_out(['ok' => false, 'message' => $e->getMessage()], 400);
} catch (Throwable $e) {
    sp_out(['ok' => false, 'message' => 'Erreur : ' . $e->getMessage()], 500);
}
