<?php
/**
 * RGPD — JSON actions. Reads with GET; writes with GET + session token (shared-hosting WAFs
 * block POST, see competplus-store), JSON payloads in base64url ("p").
 * Right: Participants (pEntries), as Ianseo's archer sheet; changing a refusal needs read-write.
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/rgpd.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function rg_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$tid = rg_tour_id();
$acl = (int)checkFullACL(AclParticipants, 'pEntries', AclReadOnly, false);
if ($acl < AclReadOnly) {
    rg_out(['ok' => false, 'message' => 'Votre compte Ianseo n’a pas accès aux participants.'], 403);
}
$canWrite = $acl >= AclReadWrite;
$action = (string)($_GET['action'] ?? 'state');
$q = fn(string $k): string => trim((string)($_GET[$k] ?? ''));

$state = function (array $extra = []) use ($tid, $canWrite): void {
    $tour = $tid ? (rg_rows('SELECT ToCode, ToName FROM Tournament WHERE ToId=' . $tid)[0] ?? []) : [];
    $reports = [];
    foreach (RG_REPORTS as $k => $r) {
        $reports[] = ['key' => $k, 'title' => $r[0], 'group' => $r[1]];
    }
    rg_out(['ok' => true] + $extra + [
        'tournament' => $tour ? ['code' => (string)$tour['ToCode'], 'name' => (string)$tour['ToName']] : null,
        'entries' => rg_entries($tid),
        'reports' => $reports,
        'canWrite' => $canWrite, 'version' => RG_VERSION,
    ]);
};

try {
    if ($action === 'state') {
        $state();
    }
    if ($action !== 'set') {
        rg_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
    }
    if (!$canWrite) {
        rg_out(['ok' => false, 'message' => 'Votre compte Ianseo ne peut pas modifier les participants (droit « Participants »).'], 403);
    }
    if (!hash_equals(rg_csrf_token(), $q('token'))) {
        rg_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
    }
    if (!$tid) {
        rg_out(['ok' => false, 'message' => 'Ouvrez d’abord une compétition dans Ianseo.'], 400);
    }
    $raw = base64_decode(strtr($q('p'), '-_', '+/'), true);
    $p = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($p) || !is_array($p['ids'] ?? null) || !$p['ids']) {
        rg_out(['ok' => false, 'message' => 'Aucun archer choisi.'], 400);
    }
    $refuses = !empty($p['refuses']);
    $n = rg_set($tid, $p['ids'], $refuses);
    $state(['message' => $n === 0 ? 'Aucun archer modifié.'
        : ($refuses ? $n . ' archer(s) marqué(s) : refus de publication.' : $n . ' archer(s) : publication à nouveau autorisée.')]);
} catch (InvalidArgumentException $e) {
    rg_out(['ok' => false, 'message' => $e->getMessage()], 400);
} catch (Throwable $e) {
    rg_out(['ok' => false, 'message' => 'Erreur : ' . $e->getMessage()], 500);
}
