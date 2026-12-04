<?php
/**
 * Score finales — JSON actions. "state" reads every finals match; "save" takes one match
 * (base64url JSON "p", GET or POST) with the session token, writes it as Ianseo's table view does
 * and lets Ianseo decide it, then answers with the new state.
 * Rights: Phases finales individuelles / par équipes (AclIndividuals / AclTeams), as Ianseo's own
 * score entry pages; writing needs read-write and an unlocked competition.
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/score.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function sf_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$tid = sf_tour_id();
$aclInd = (int)checkFullACL(AclIndividuals, '', AclReadOnly, false);
$aclTeam = (int)checkFullACL(AclTeams, '', AclReadOnly, false);
if ($aclInd < AclReadOnly && $aclTeam < AclReadOnly) {
    sf_out(['ok' => false, 'message' => 'Votre compte Ianseo n’a pas accès aux phases finales.'], 403);
}
$blocked = fn(string $bit): bool => $tid && function_exists('IsBlocked') && defined($bit) && IsBlocked(constant($bit));
$write = [
    0 => $aclInd >= AclReadWrite && !$blocked('BIT_BLOCK_IND'),
    1 => $aclTeam >= AclReadWrite && !$blocked('BIT_BLOCK_TEAM'),
];
$in = fn(string $k): string => trim((string)($_POST[$k] ?? $_GET[$k] ?? ''));
$action = $in('action') ?: 'state';

try {
    if (!$tid) {
        sf_out(['ok' => true, 'tournament' => null, 'version' => SF_VERSION]);
    }
    if ($action === 'save') {
        if (!hash_equals(sf_csrf_token(), $in('token'))) {
            sf_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
        }
        $raw = base64_decode(strtr($in('p'), '-_', '+/'), true);
        $p = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($p)) {
            throw new InvalidArgumentException('Données illisibles.');
        }
        $team = (int)($p['team'] ?? 0) ? 1 : 0;
        if (!$write[$team]) {
            sf_out(['ok' => false, 'message' => $team
                ? 'Lecture seule : droit « Phases finales par équipes » nécessaire, ou compétition verrouillée.'
                : 'Lecture seule : droit « Phases finales individuelles » nécessaire, ou compétition verrouillée.'], 403);
        }
        sf_save($tid, $p);
    } elseif ($action !== 'state') {
        sf_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
    }
    $matches = array_values(array_filter(sf_matches($tid), fn($m) => $m['team'] ? $aclTeam >= AclReadOnly : $aclInd >= AclReadOnly));
    $tour = sf_rows('SELECT ToCode, ToName FROM Tournament WHERE ToId=' . $tid)[0] ?? [];
    sf_out([
        'ok' => true,
        'saved' => $action === 'save',
        'tournament' => ['code' => (string)($tour['ToCode'] ?? ''), 'name' => (string)($tour['ToName'] ?? '')],
        'matches' => $matches,
        'canWrite' => $write,
        'version' => SF_VERSION,
    ]);
} catch (InvalidArgumentException $e) {
    sf_out(['ok' => false, 'message' => $e->getMessage()], 400);
} catch (Throwable $e) {
    sf_out(['ok' => false, 'message' => 'Erreur : ' . $e->getMessage()], 500);
}
