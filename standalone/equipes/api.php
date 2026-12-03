<?php
/**
 * Équipes — JSON actions. Reads with GET; writes with GET + session token (shared-hosting WAFs block
 * POST, see competplus-store), JSON payloads in base64url ("p").
 * Rights, as Ianseo's own screens: archers' team flags need the Participants right (pEntries),
 * creating or deleting a team event needs the Competition right (cData). Writes are refused while
 * Ianseo locks participants (or competition data, for events), and for an event whose matches
 * already have a score.
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/teams.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function eq_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$tid = eq_tour_id();
if (!$tid) {
    eq_out(['ok' => false, 'message' => 'Ouvrez d’abord une compétition dans Ianseo.'], 400);
}
$canPart = (int)checkFullACL(AclParticipants, 'pEntries', AclReadOnly, false) >= AclReadWrite;
$canComp = (int)checkFullACL(AclCompetition, 'cData', AclReadOnly, false) >= AclReadWrite;
$blocked = fn($bit) => function_exists('IsBlocked') && defined($bit) && IsBlocked(constant($bit));
$lockPart = $blocked('BIT_BLOCK_PARTICIPANT');
$lockComp = $blocked('BIT_BLOCK_TOURDATA');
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
$state = function (array $extra = []) use ($tid, $canPart, $canComp, $lockPart, $lockComp): void {
    $tour = eq_one('SELECT ToCode, ToName FROM Tournament WHERE ToId=' . $tid) ?? [];
    eq_out(['ok' => true] + $extra + eq_state($tid) + [
        'tournament' => ['code' => (string)($tour['ToCode'] ?? ''), 'name' => (string)($tour['ToName'] ?? '')],
        'canPart' => $canPart, 'canComp' => $canComp, 'lockPart' => $lockPart, 'lockComp' => $lockComp, 'version' => EQ_VERSION,
    ]);
};

try {
    // which right and lock each write needs
    $needs = [
        'createEvent' => 'comp', 'deleteEvent' => 'comp', 'disable' => 'both',
        'createTeam' => 'part', 'deleteTeam' => 'part', 'add' => 'part', 'remove' => 'part', 'fixSeconds' => 'part', 'recalc' => 'part',
    ];
    if (isset($needs[$action])) {
        $need = $needs[$action];
        if (($need !== 'part' && !$canComp) || ($need !== 'comp' && !$canPart)) {
            eq_out(['ok' => false, 'message' => $need === 'comp' || ($need === 'both' && !$canComp)
                ? 'Votre compte Ianseo ne peut pas modifier les épreuves (droit « Compétition »).'
                : 'Votre compte Ianseo ne peut pas modifier les participants (droit « Participants »).'], 403);
        }
        if (($need !== 'part' && $lockComp) || ($need !== 'comp' && $lockPart)) {
            eq_out(['ok' => false, 'message' => 'Ianseo verrouille ' . ($need !== 'part' && $lockComp ? 'les données de la compétition' : 'les participants') . ' : déverrouillez-les pour continuer.'], 409);
        }
        if (!hash_equals(eq_csrf_token(), $q('token'))) {
            eq_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
        }
        $ev = $q('event');
        if ($ev !== '' && eq_started($tid, $ev)) {
            eq_out(['ok' => false, 'message' => 'Les matchs de l’épreuve ' . $ev . ' ont déjà des scores : ses équipes ne changent plus.'], 409);
        }
    }

    switch ($action) {
        case 'state':
            $state();

        case 'createEvent':
            $code = eq_create_event($tid, $payload());
            $state(['message' => 'Épreuve ' . $code . ' créée dans Ianseo. Ses équipes se forment dès que des archers ont son drapeau.', 'select' => $code]);

        case 'deleteEvent':
            $ev = $q('event');
            if (!isset(eq_events($tid)[$ev])) {
                throw new InvalidArgumentException('Épreuve inconnue.');
            }
            eq_delete_event($tid, $ev);
            $state(['message' => 'Épreuve ' . $ev . ' supprimée (ses règles et ses équipes avec). Les drapeaux des archers sont inchangés.']);

        case 'disable':
            if ($started = eq_started($tid)) {
                eq_out(['ok' => false, 'message' => $started . ' match(s) par équipe ont déjà un score : on ne désactive pas les équipes en cours d’épreuve.'], 409);
            }
            $res = eq_disable($tid, !empty($payload()['deleteEvents']));
            $f = $res['flags'];
            $state(['message' => 'Équipes désactivées : « Tir par Équipe » retiré à ' . $f['cl'] . ' archer(s), « Épreuve par Équipe » à ' . $f['fe'] . ', « Épreuve Équipe Mixte » à ' . $f['mx'] . '.'
                . ($res['deleted'] ? ' Épreuve(s) supprimée(s) : ' . implode(', ', $res['deleted']) . '.' : '')]);

        case 'createTeam':
            $d = $payload();
            $t = eq_create_team($tid, $q('event'), (string)($d['code'] ?? ''), (string)($d['name'] ?? ''));
            $state(['message' => 'Équipe ' . $t['code'] . ' — ' . $t['name'] . ' créée. Glissez-y des archers.']);

        case 'deleteTeam':
            eq_drop_team($tid, $q('event'), (int)$q('co'));
            $state(['message' => 'Équipe vide retirée.']);

        case 'add':
            $ev = $q('event');
            $res = eq_add($tid, $ev, (int)$q('id'), (int)$q('co'));
            $ok = eq_events($tid)[$ev]['mixed'] ? '« Épreuve Équipe Mixte »' : '« Épreuve par Équipe »';
            $state(['message' => $res['name'] . ' ajouté(e) à ' . $res['team'] . ($res['from'] !== '' ? ' (quitte ' . $res['from'] . ')' : '') . ' : ' . $ok . ' passe à Oui.']);

        case 'remove':
            $ev = $q('event');
            $res = eq_remove($tid, $ev, (int)$q('id'));
            $ok = eq_events($tid)[$ev]['mixed'] ? '« Épreuve Équipe Mixte »' : '« Épreuve par Équipe »';
            $state(['message' => $res['name'] . ' retiré(e) : ' . $ok . ' passe à Non.'
                . ($res['also'] ? ' Ce drapeau servait aussi à : ' . implode(', ', $res['also']) . ' — il en sort aussi.' : '')]);

        case 'fixSeconds':
            $n = eq_fix_seconds($tid);
            $state(['message' => $n ? 'Drapeaux équipe retirés à ' . $n . ' autre(s) tir(s).' : 'Aucun autre tir n’avait de drapeau équipe.']);

        case 'recalc':
            eq_recalc();
            $state(['message' => 'Équipes recalculées par Ianseo.']);

        default:
            eq_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
    }
} catch (InvalidArgumentException $e) {
    eq_out(['ok' => false, 'message' => $e->getMessage()], 400);
} catch (RuntimeException $e) {
    eq_out(['ok' => false, 'message' => $e->getMessage()], 409);
} catch (Throwable $e) {
    eq_out(['ok' => false, 'message' => 'Erreur : ' . $e->getMessage()], 500);
}
