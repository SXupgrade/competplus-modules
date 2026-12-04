<?php
/**
 * Matchs de classement — JSON actions. "state" reads; "create" and "remove" (POST, session token)
 * act on one mother event. Right: Compétition ▸ Données (cData) as Ianseo's own event list;
 * writing needs read-write and an unlocked competition.
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/classement.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function mc_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$tid = mc_tour_id();
$acl = (int)checkFullACL(AclCompetition, 'cData', AclReadOnly, false);
if ($acl < AclReadOnly) {
    mc_out(['ok' => false, 'message' => 'Votre compte Ianseo n’a pas accès aux épreuves.'], 403);
}
$canWrite = $acl >= AclReadWrite;
$locked = $tid && function_exists('IsBlocked') && defined('BIT_BLOCK_TOURDATA') && IsBlocked(BIT_BLOCK_TOURDATA);
$in = fn(string $k): string => trim((string)($_POST[$k] ?? $_GET[$k] ?? ''));
$action = $in('action') ?: 'state';

try {
    if (!$tid) {
        mc_out(['ok' => true, 'tournament' => null, 'version' => MC_VERSION]);
    }
    $done = null;
    if ($action === 'create' || $action === 'remove') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            mc_out(['ok' => false, 'message' => 'Requête invalide.'], 405);
        }
        if (!$canWrite) {
            mc_out(['ok' => false, 'message' => 'Lecture seule : droit « Données de la compétition » nécessaire.'], 403);
        }
        if ($locked) {
            mc_out(['ok' => false, 'message' => 'Compétition verrouillée dans Ianseo.'], 409);
        }
        if (!hash_equals(mc_csrf_token(), $in('token'))) {
            mc_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
        }
        $team = $in('team') === '1' ? 1 : 0;
        $code = $in('event');
        $done = $action === 'create' ? mc_create($tid, $team, $code) : mc_remove($tid, $team, $code);
    } elseif ($action !== 'state') {
        mc_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
    }
    $tour = mc_rows('SELECT ToCode, ToName FROM Tournament WHERE ToId=' . $tid)[0] ?? [];
    mc_out([
        'ok' => true,
        'action' => $action,
        'done' => $done,
        'tournament' => ['code' => (string)($tour['ToCode'] ?? ''), 'name' => (string)($tour['ToName'] ?? '')],
        'events' => mc_state($tid),
        'canWrite' => $canWrite && !$locked,
        'locked' => (bool)$locked,
        'planif' => is_dir(dirname(__DIR__) . '/planif-finales'),
        'version' => MC_VERSION,
    ]);
} catch (InvalidArgumentException | RuntimeException $e) {
    mc_out(['ok' => false, 'message' => $e->getMessage()], 400);
}
