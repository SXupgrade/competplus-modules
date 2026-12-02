<?php
/**
 * Result'Anseo — JSON actions. Reads with GET; writes with GET + session token (shared-hosting WAFs
 * block POST, see competplus-store) and JSON payloads in base64url ("p"). Each write checks the
 * matching Ianseo right and lock (lib/resultanseo.php, ra_require()).
 */
define('RA_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/resultanseo.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function ra_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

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

if ($action === 'tournaments') {
    ra_out(['ok' => true, 'tournaments' => ra_tournaments(), 'current' => ra_tour_id()]);
}
$tid = ra_tour_id();
if (!$tid) {
    ra_out(['ok' => false, 'noTournament' => true, 'message' => 'Aucune compétition ouverte.'], 400);
}
$reads = ['state', 'lookup', 'ranking', 'ties'];
try {
    if (!in_array($action, $reads, true) && !hash_equals(ra_csrf_token(), $q('token'))) {
        ra_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
    }
    $extra = [];
    switch ($action) {
        case 'state':
            break;
        case 'lookup':
            ra_out(['ok' => true, 'results' => ra_lookup($tid, $q('q'))]);
        case 'ranking':
            ra_out(['ok' => true, 'ranking' => ra_ranking($tid, $payload())]);
        case 'ties':
            ra_out(['ok' => true, 'ties' => ra_ties($tid)]);
        case 'saveEntry':
            $extra['entry'] = ra_save_entry($tid, $payload());
            break;
        case 'deleteEntry':
            ra_delete_entry($tid, (int)$q('id'));
            break;
        case 'saveStaff':
            $extra['staffId'] = ra_save_staff($tid, $payload());
            break;
        case 'deleteStaff':
            ra_delete_staff($tid, (int)$q('id'));
            break;
        case 'saveTournament':
            ra_save_tournament($tid, $payload());
            break;
        case 'place':
            $extra['place'] = ra_place($tid, (int)$q('id'), (int)$q('session'), (int)$q('target'), $q('letter'));
            break;
        case 'generate':
            $extra['generate'] = ra_generate($tid, (int)$q('session'), $q('mode') === 'all' ? 'all' : 'missing', $q('confirm') === '1');
            break;
        case 'saveScores':
            $extra['scores'] = ra_save_scores($tid, (array)($payload()['rows'] ?? []));
            break;
        default:
            ra_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
    }
    ra_out(['ok' => true, 'state' => ra_state($tid)] + $extra);
} catch (InvalidArgumentException $e) {
    ra_out(['ok' => false, 'message' => $e->getMessage()], 400);
} catch (RuntimeException $e) {
    ra_out(['ok' => false, 'message' => $e->getMessage()], in_array($e->getCode(), [403, 423], true) ? $e->getCode() : 500);
} catch (Throwable $e) {
    ra_out(['ok' => false, 'message' => 'Erreur : ' . $e->getMessage()], 500);
}
