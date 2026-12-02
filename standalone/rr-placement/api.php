<?php
/**
 * Placement des poules — JSON actions. Reads with GET; writes with GET + session token (shared-hosting
 * WAFs block POST, see competplus-store), JSON payloads in base64url ("p").
 * Right: Ianseo's round robin right (AclRobin), read to see, read/write to place. The writes are
 * refused while the qualification is locked (BIT_BLOCK_QUAL), as Ianseo's own assignment.
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/placement.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function rrp_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$tid = rrp_tour_id();
if (!$tid) {
    rrp_out(['ok' => false, 'message' => 'Ouvrez d’abord une compétition dans Ianseo.'], 400);
}
$canWrite = (int)checkFullACL(AclRobin, '', AclReadOnly, false) >= AclReadWrite;
$locked = function_exists('IsBlocked') && defined('BIT_BLOCK_QUAL') && IsBlocked(BIT_BLOCK_QUAL);
$action = (string)($_GET['action'] ?? 'state');
$q = fn(string $k): string => trim((string)($_GET[$k] ?? ''));
$payload = function () use ($q): array {
    $raw = base64_decode(strtr($q('p'), '-_', '+/'), true);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data)) {
        throw new InvalidArgumentException('Données illisibles.');
    }
    return $data;
};

try {
    $team = (int)$q('team') ? 1 : 0;
    $ev = $q('event');
    if ($action !== 'state' && !rrp_event_known($tid, $team, $ev)) {
        rrp_out(['ok' => false, 'message' => 'Cette épreuve n’a pas de round robin rempli d’après les qualifications.'], 404);
    }
    $writes = ['apply', 'save', 'ianseo'];
    if (in_array($action, $writes, true)) {
        if (!$canWrite) {
            rrp_out(['ok' => false, 'message' => 'Votre compte Ianseo peut consulter les poules, pas les modifier (droit « Round robin »).'], 403);
        }
        if ($locked) {
            rrp_out(['ok' => false, 'message' => 'Les qualifications sont verrouillées dans Ianseo : déverrouillez-les pour changer les poules.'], 409);
        }
        if (!hash_equals(rrp_csrf_token(), $q('token'))) {
            rrp_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
        }
    }
    $user = (string)($_SESSION['AUTH_User'] ?? '');

    switch ($action) {
        case 'state':
            $tour = rrp_one('SELECT ToCode, ToName, ToWhere FROM Tournament WHERE ToId=' . $tid) ?? [];
            $events = rrp_events($tid);
            $out = [
                'ok' => true,
                'tournament' => ['code' => (string)($tour['ToCode'] ?? ''), 'name' => (string)($tour['ToName'] ?? ''), 'where' => (string)($tour['ToWhere'] ?? '')],
                'events' => $events,
                'canWrite' => $canWrite,
                'locked' => $locked,
                'version' => RRP_VERSION,
            ];
            if ($ev !== '' && rrp_event_known($tid, $team, $ev)) {
                $out['event'] = rrp_event_state($tid, $team, $ev);
            } elseif ($events) {
                $out['event'] = rrp_event_state($tid, $events[0]['team'], $events[0]['code']);
            }
            rrp_out($out);

        case 'parse':
            $data = $payload();
            $state = rrp_event_state($tid, $team, $ev);
            $res = rrp_parse_paste((string)($data['text'] ?? ''), $state['pool'], array_map('strval', (array)($data['order'] ?? $state['order'])));
            rrp_out(['ok' => true] + $res);

        case 'save':
            $data = $payload();
            rrp_store_order($tid, $team, $ev, array_map('strval', (array)($data['order'] ?? [])));
            rrp_out(['ok' => true, 'message' => 'Ordre enregistré pour cette épreuve (pas encore appliqué aux poules).', 'event' => rrp_event_state($tid, $team, $ev)]);

        case 'apply':
            $data = $payload();
            $res = rrp_apply($tid, $team, $ev, array_map('strval', (array)($data['order'] ?? [])), $user);
            rrp_out(['ok' => true, 'message' => 'Placement appliqué : ' . $res['placed'] . ' place(s) sur ' . $res['places'] . ' remplie(s).', 'event' => rrp_event_state($tid, $team, $ev)]);

        case 'ianseo':
            $state = rrp_event_state($tid, $team, $ev);
            if (!$state['hasQual']) {
                rrp_out(['ok' => false, 'message' => 'Ianseo n’a pas encore de classement de qualification pour cette épreuve.'], 409);
            }
            $res = rrp_apply($tid, $team, $ev, $state['ianseo'], $user);
            rrp_out(['ok' => true, 'message' => 'Placement d’Ianseo remis (ordre des qualifications) : ' . $res['placed'] . ' place(s) remplie(s).', 'event' => rrp_event_state($tid, $team, $ev)]);

        default:
            rrp_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
    }
} catch (InvalidArgumentException $e) {
    rrp_out(['ok' => false, 'message' => $e->getMessage()], 400);
} catch (RuntimeException $e) {
    rrp_out(['ok' => false, 'message' => $e->getMessage()], 409);
} catch (Throwable $e) {
    rrp_out(['ok' => false, 'message' => 'Erreur : ' . $e->getMessage()], 500);
}
