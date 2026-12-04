<?php
/**
 * Planif finales — JSON actions. "state" reads; "save" takes the whole plan (base64url JSON "p",
 * GET or POST for a long plan) with the session token, keeps it and writes it into Ianseo.
 * Right: Compétition ▸ Programmation (cSchedule), as Ianseo's own scheduling pages; writing
 * needs read-write and an unlocked competition.
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/planif.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function pf_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$tid = pf_tour_id();
$acl = (int)checkFullACL(AclCompetition, 'cSchedule', AclReadOnly, false);
if ($acl < AclReadOnly) {
    pf_out(['ok' => false, 'message' => 'Votre compte Ianseo n’a pas accès à la programmation.'], 403);
}
$canWrite = $acl >= AclReadWrite;
$locked = $tid && function_exists('IsBlocked') && defined('BIT_BLOCK_TOURDATA') && IsBlocked(BIT_BLOCK_TOURDATA);
$in = fn(string $k): string => trim((string)($_POST[$k] ?? $_GET[$k] ?? ''));
$action = $in('action') ?: 'state';

try {
    if (!$tid) {
        pf_out(['ok' => true, 'tournament' => null, 'version' => PF_VERSION]);
    }
    $events = pf_events($tid);
    $days = pf_days($tid);
    if ($action === 'save') {
        if (!$canWrite) {
            pf_out(['ok' => false, 'message' => 'Lecture seule : droit « Programmation » nécessaire.'], 403);
        }
        if ($locked) {
            pf_out(['ok' => false, 'message' => 'Compétition verrouillée dans Ianseo.'], 409);
        }
        if (!hash_equals(pf_csrf_token(), $in('token'))) {
            pf_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
        }
        $raw = base64_decode(strtr($in('p'), '-_', '+/'), true);
        $p = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($p)) {
            throw new InvalidArgumentException('Données illisibles.');
        }
        $plan = pf_plan_clean($p, $events, $days);
        $before = pf_plan_load($tid) ?? [];
        pf_apply($tid, $plan, $before, $events);
        pf_plan_save($tid, $plan);
        $events = pf_events($tid); // archers-per-target bits as now written
    } elseif ($action !== 'state') {
        pf_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
    }
    $plan = pf_plan_load($tid);
    $imported = false;
    if ($plan === null) {
        $plan = pf_import($tid, $events);
        $imported = (bool)$plan['blocks'];
    }
    $tour = pf_rows('SELECT ToCode, ToName FROM Tournament WHERE ToId=' . $tid)[0] ?? [];
    pf_out([
        'ok' => true,
        'saved' => $action === 'save',
        'tournament' => ['code' => (string)($tour['ToCode'] ?? ''), 'name' => (string)($tour['ToName'] ?? '')],
        'days' => $days,
        'events' => $events,
        'plan' => $plan,
        'imported' => $imported,
        'drift' => $imported ? [] : pf_drift($tid, $plan, $events),
        'canWrite' => $canWrite && !$locked,
        'locked' => (bool)$locked,
        'version' => PF_VERSION,
    ]);
} catch (InvalidArgumentException $e) {
    pf_out(['ok' => false, 'message' => $e->getMessage()], 400);
} catch (Throwable $e) {
    pf_out(['ok' => false, 'message' => 'Erreur : ' . $e->getMessage()], 500);
}
