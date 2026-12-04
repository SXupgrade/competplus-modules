<?php
/**
 * Smart FOP — JSON actions. "state" reads; "session" (targets of a session, or back to Ianseo's
 * computation), "train" / "traindel" (a training or any phase placed on the field) write — POST,
 * with the session token, the change as base64url JSON "p" — and answer with the new state.
 * Right: Compétition ▸ Programmation (cSchedule), as Ianseo's own page; writing needs read-write
 * and an unlocked competition.
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/fop.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function fp_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$tid = fp_tour_id();
$acl = (int)checkFullACL(AclCompetition, 'cSchedule', AclReadOnly, false);
if ($acl < AclReadOnly) {
    fp_out(['ok' => false, 'message' => 'Votre compte Ianseo n’a pas accès à la programmation.'], 403);
}
$canWrite = $acl >= AclReadWrite;
$locked = $tid && function_exists('IsBlocked') && defined('BIT_BLOCK_TOURDATA') && IsBlocked(BIT_BLOCK_TOURDATA);
$action = (string)($_POST['action'] ?? $_GET['action'] ?? 'state');

try {
    if (!$tid) {
        fp_out(['ok' => true, 'tournament' => null, 'version' => FP_VERSION]);
    }
    $saved = '';
    if ($action !== 'state') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            fp_out(['ok' => false, 'message' => 'Méthode non permise.'], 405);
        }
        if (!$canWrite) {
            fp_out(['ok' => false, 'message' => 'Lecture seule : droit « Programmation » nécessaire.'], 403);
        }
        if ($locked) {
            fp_out(['ok' => false, 'message' => 'Compétition verrouillée dans Ianseo.'], 409);
        }
        if (!hash_equals(fp_csrf_token(), (string)($_POST['token'] ?? ''))) {
            fp_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
        }
        $raw = base64_decode(strtr((string)($_POST['p'] ?? ''), '-_', '+/'), true);
        $p = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($p)) {
            throw new InvalidArgumentException('Données illisibles.');
        }
        switch ($action) {
            case 'session':
                fp_session_save($tid, $p);
                $saved = 'S:' . ($p['type'] ?? '') . ':' . (int)($p['session'] ?? 0) . ':' . (int)($p['distance'] ?? 0);
                break;
            case 'train':
                $saved = 'Z:' . fp_train_save($tid, $p);
                break;
            case 'traindel':
                fp_train_delete($tid, (string)($p['uid'] ?? ''));
                break;
            default:
                fp_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
        }
    }
    $blocks = fp_blocks($tid);
    fp_out([
        'ok' => true,
        'saved' => $saved,
        'tournament' => fp_tournament($tid),
        'days' => fp_days($tid, $blocks),
        'field' => fp_field($tid, $blocks),
        'blocks' => $blocks,
        'choices' => fp_choices($tid),
        'canWrite' => $canWrite && !$locked,
        'locked' => (bool)$locked,
        'planif' => is_dir(dirname(__DIR__) . '/planif-finales'),
        'planning' => is_dir(dirname(__DIR__) . '/smart-planning'),
        'version' => FP_VERSION,
    ]);
} catch (InvalidArgumentException $e) {
    fp_out(['ok' => false, 'message' => $e->getMessage()], 400);
} catch (Throwable $e) {
    fp_out(['ok' => false, 'message' => 'Erreur : ' . $e->getMessage()], 500);
}
