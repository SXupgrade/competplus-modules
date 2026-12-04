<?php
/**
 * Matchs de classement — creates, in one click, the placement events of a bracket ("mother"
 * event): the losers of each round shoot on for their places, then their own losers, and so on,
 * down to every place.
 *
 * Ianseo's model (Common/Lib/Fun_Phases.inc.php, moveToNextPhaseLoosers / …Team):
 *   - an event whose EvCodeParent is X, with EvCodeParentWinnerBranch 0 and whose first phase is
 *     the phase that follows phase p, receives the losers of phase p of X: the loser of MatchNo m
 *     goes to MatchNo floor(m/2) of the child, i.e. the bracket order is kept;
 *   - the losers of the semi-finals shoot the bronze final inside the same bracket: a bracket of
 *     4 already gives all of its 4 places;
 *   - EvWinnerFinalRank is the place of the child's winner; Ianseo ranks the child from there.
 *
 * So for an event starting at phase F (1/F) whose winner takes place R, the losers of every full
 * round p (p = F … 4, powers of two only) go to a child starting at p/2, with p archers, for the
 * places R+p … R+2p-1; the same applies again to each child. Nothing to ask the user.
 * The events, their grids (Finals / TeamFinals), their EventClass rows and their Individuals are
 * written as Ianseo's own "Liste des épreuves" page does when an event is added.
 */

const MC_CODE_LEN = 10;   // Events.EvCode
const MC_NAME_LEN = 64;   // Events.EvEventName

function mc_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function mc_csrf_token(): string
{
    if (empty($_SESSION['mc_csrf'])) {
        $_SESSION['mc_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['mc_csrf'];
}

function mc_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

/* ---------- pure rules ---------- */

/** The rounds of a bracket starting at $start whose losers can shoot on: 64 … 4, powers of two only. */
function mc_loser_rounds(int $start): array
{
    $out = [];
    foreach ([64, 32, 16, 8, 4] as $p) {
        if ($p <= $start) {
            $out[] = $p;
        }
    }
    return $out;
}

/** Ianseo's name of a phase, as its pages show it. */
function mc_phase_label(int $p): string
{
    return [0 => 'Finale', 1 => 'Bronze', 2 => '1/2'][$p] ?? '1/' . $p;
}

/** "S1HCL" + places 9–16 → "S1HCL916", cut to fit Events.EvCode. */
function mc_code(string $root, int $from, int $to): string
{
    $tail = $from . $to;
    return substr($root, 0, MC_CODE_LEN - strlen($tail)) . $tail;
}

function mc_name(string $rootName, int $from, int $to): string
{
    $tail = ' - places ' . $from . '-' . $to;
    return mb_substr($rootName, 0, MC_NAME_LEN - mb_strlen($tail)) . $tail;
}

/**
 * The whole tree of placement events under $root, as it should be.
 *
 * $events: every event of the same kind (individual or team), each
 *   ['code', 'name', 'start', 'rank', 'parent', 'winnerBranch'].
 * Returns the nodes in creation order (a parent before its children):
 *   ['code', 'name', 'parent', 'start', 'rank', 'size', 'from', 'to', 'round', 'exists', 'depth'].
 * An existing child (same parent, loser branch, same first phase) is kept whatever its code; a new
 * code that is already taken by another event gets a letter.
 */
function mc_tree(array $root, array $events): array
{
    $taken = [];
    foreach ($events as $e) {
        $taken[strtoupper((string)$e['code'])] = true;
    }
    $out = [];
    $walk = function (array $ev, int $depth) use (&$walk, &$out, &$taken, $events, $root) {
        foreach (mc_loser_rounds((int)$ev['start']) as $p) {
            $start = intdiv($p, 2);
            $rank = (int)$ev['rank'] + $p;
            $have = null;
            foreach ($events as $e) {
                if ((string)$e['parent'] === (string)$ev['code'] && empty($e['winnerBranch']) && (int)$e['start'] === $start) {
                    $have = $e;
                    break;
                }
            }
            if ($have) {
                $node = [
                    'code' => (string)$have['code'], 'name' => (string)$have['name'],
                    'rank' => max(1, (int)$have['rank']), 'exists' => true,
                ];
            } else {
                $base = mc_code((string)$root['code'], $rank, $rank + $p - 1);
                $code = $base;
                for ($i = 0; isset($taken[strtoupper($code)]) && $i < 26; $i++) {
                    $code = substr($base, 0, MC_CODE_LEN - 1) . chr(65 + $i);
                }
                if (isset($taken[strtoupper($code)])) {
                    throw new RuntimeException('Aucun code libre pour les places ' . $rank . '-' . ($rank + $p - 1) . '.');
                }
                $taken[strtoupper($code)] = true;
                $node = [
                    'code' => $code, 'name' => mc_name((string)$root['name'], $rank, $rank + $p - 1),
                    'rank' => $rank, 'exists' => false,
                ];
            }
            $node += [
                'parent' => (string)$ev['code'], 'start' => $start, 'size' => $p,
                'from' => $node['rank'], 'to' => $node['rank'] + $p - 1,
                'round' => mc_phase_label($p), 'depth' => $depth,
            ];
            $out[] = $node;
            $walk(['code' => $node['code'], 'start' => $start, 'rank' => $node['rank']], $depth + 1);
        }
    };
    $walk(['code' => (string)$root['code'], 'start' => (int)$root['start'], 'rank' => max(1, (int)$root['rank'])], 1);
    return $out;
}

/* ---------- Ianseo data ---------- */

/** Every event with a bracket, individual (0) or team (1), as mc_tree() wants them. */
function mc_events(int $tid, int $team): array
{
    $out = [];
    foreach (mc_rows("SELECT EvCode, EvEventName, EvFinalFirstPhase, EvWinnerFinalRank, EvCodeParent, EvCodeParentWinnerBranch,
            EvElimType, EvProgr, EvNumQualified
        FROM Events WHERE EvTournament=$tid AND EvTeamEvent=$team ORDER BY EvProgr, EvCode") as $r) {
        $out[] = [
            'code' => (string)$r['EvCode'], 'name' => (string)$r['EvEventName'],
            'start' => (int)$r['EvFinalFirstPhase'], 'rank' => (int)$r['EvWinnerFinalRank'],
            'parent' => (string)$r['EvCodeParent'], 'winnerBranch' => (int)$r['EvCodeParentWinnerBranch'] === 1,
            'rr' => (int)$r['EvElimType'] === 5, 'qualified' => (int)$r['EvNumQualified'],
        ];
    }
    return $out;
}

/** The mother events (no parent, a bracket of 8 archers or more) and their trees. */
function mc_state(int $tid): array
{
    $out = [];
    foreach ([0, 1] as $team) {
        $events = mc_events($tid, $team);
        foreach ($events as $e) {
            if ($e['parent'] !== '' || $e['rr'] || $e['start'] < 4) {
                continue;
            }
            $tree = mc_tree($e, $events);
            $out[] = [
                'key' => $team . '|' . $e['code'], 'team' => $team, 'code' => $e['code'], 'name' => $e['name'],
                'start' => $e['start'], 'round' => mc_phase_label($e['start']), 'rank' => max(1, $e['rank']),
                'size' => $e['qualified'], 'tree' => $tree,
                'missing' => count(array_filter($tree, fn($n) => !$n['exists'])),
                'extra' => mc_extra($e['code'], $events, $tree),
            ];
        }
    }
    return $out;
}

/** Loser-branch descendants of $root that are not in the tree (made by hand in Ianseo). */
function mc_extra(string $root, array $events, array $tree): array
{
    $in = array_flip(array_column($tree, 'code'));
    $out = [];
    $todo = [$root];
    while ($todo) {
        $code = array_shift($todo);
        foreach ($events as $e) {
            if ($e['parent'] === $code && !$e['winnerBranch']) {
                $todo[] = $e['code'];
                if (!isset($in[$e['code']])) {
                    $out[] = $e['code'];
                }
            }
        }
    }
    return $out;
}

/**
 * Creates the missing placement events of one mother event. Each new event copies its parent's
 * settings (target, distance, match mode, ends, arrows…) and EventClass rows, then gets its grid,
 * as Final/ListEvents-action.php does, and its Individuals (MakeIndividuals). Losers of rounds
 * already shot are brought down with Ianseo's own functions. Returns the codes created.
 */
function mc_create(int $tid, int $team, string $rootCode): array
{
    $events = mc_events($tid, $team);
    $root = null;
    foreach ($events as $e) {
        if ($e['code'] === $rootCode && $e['parent'] === '' && !$e['rr'] && $e['start'] >= 4) {
            $root = $e;
        }
    }
    if (!$root) {
        throw new InvalidArgumentException('Épreuve introuvable ou sans tableau d’au moins 8.');
    }
    $tree = mc_tree($root, $events);
    $cols = array_column(mc_rows('SHOW COLUMNS FROM Events'), 'Field');
    $progr = (int)(mc_rows("SELECT MAX(EvProgr) m FROM Events WHERE EvTournament=$tid")[0]['m'] ?? 0);
    $now = StrSafe_DB(date('Y-m-d H:i:s'));
    $created = [];
    foreach ($tree as $n) {
        if ($n['exists']) {
            continue;
        }
        $set = [
            'EvCode' => StrSafe_DB($n['code']),
            'EvEventName' => StrSafe_DB($n['name']),
            'EvProgr' => ++$progr,
            'EvFinalFirstPhase' => (int)$n['start'],
            'EvNumQualified' => (int)$n['size'],
            'EvFirstQualified' => 1,
            'EvWinnerFinalRank' => (int)$n['rank'],
            'EvCodeParent' => StrSafe_DB($n['parent']),
            'EvCodeParentWinnerBranch' => 0,
            'EvMedals' => 0,
            'EvShootOff' => 0,
            'EvE1ShootOff' => 0,
            'EvE2ShootOff' => 0,
            'EvElimType' => 0,
            'EvElim1' => 0,
            'EvElim2' => 0,
            'EvQualLastUpdate' => 'NULL',
            'EvFinalLastUpdate' => 'NULL',
            'EvTourRules' => "''",
            'EvOdfCode' => "''",
            'EvLockResults' => 0,
        ];
        $sel = [];
        foreach ($cols as $c) {
            $sel[] = array_key_exists($c, $set) ? $set[$c] : $c;
        }
        $parent = StrSafe_DB($n['parent']);
        safe_w_sql('INSERT INTO Events (' . implode(',', $cols) . ') SELECT ' . implode(',', $sel)
            . " FROM Events WHERE EvTournament=$tid AND EvTeamEvent=$team AND EvCode=$parent");
        $code = StrSafe_DB($n['code']);
        safe_w_sql("INSERT INTO EventClass (EcCode, EcTeamEvent, EcTournament, EcClass, EcDivision, EcSubClass, EcExtraAddons, EcNumber, EcTourRules)
            SELECT $code, EcTeamEvent, EcTournament, EcClass, EcDivision, EcSubClass, EcExtraAddons, EcNumber, ''
            FROM EventClass WHERE EcTournament=$tid AND " . ($team ? 'EcTeamEvent>0' : 'EcTeamEvent=0') . " AND EcCode=$parent");
        if ($team) {
            safe_w_sql("INSERT INTO TeamFinals (TfEvent, TfMatchNo, TfTournament, TfDateTime)
                SELECT EvCode, GrMatchNo, $tid, $now FROM Events
                INNER JOIN Phases ON PhId=EvFinalFirstPhase AND (PhIndTeam & pow(2, EvTeamEvent))>0
                INNER JOIN Grids ON GrPhase<=greatest(PhId, PhLevel)
                WHERE EvTournament=$tid AND EvTeamEvent=1 AND EvCode=$code");
        } else {
            safe_w_sql("INSERT INTO Finals (FinEvent, FinMatchNo, FinTournament, FinDateTime)
                SELECT EvCode, GrMatchNo, $tid, $now FROM Events
                INNER JOIN Phases ON PhId=EvFinalFirstPhase AND (PhIndTeam & pow(2, EvTeamEvent))>0
                INNER JOIN Grids ON GrPhase<=greatest(PhId, PhLevel)
                WHERE EvTournament=$tid AND EvTeamEvent=0 AND EvCode=$code");
        }
        $created[] = $n['code'];
    }
    if ($created) {
        if (!$team) {
            require_once 'Qualification/Fun_Qualification.local.inc.php';
            $affected = [];
            MakeIndividuals($affected, $tid);
        }
        mc_bring_down($tid, $team, $tree);
    }
    return $created;
}

/** Losers of rounds already decided go down into the new events, with Ianseo's own functions. */
function mc_bring_down(int $tid, int $team, array $tree): void
{
    require_once 'Common/Lib/Fun_Phases.inc.php';
    require_once 'Final/Fun_ChangePhase.inc.php'; // move2NextPhaseTeam, used by the team version
    $tbl = $team ? 'TeamFinals' : 'Finals';
    $px = $team ? 'Tf' : 'Fin';
    foreach ($tree as $n) {
        $p = $n['size'];
        $ev = StrSafe_DB($n['parent']);
        $done = (int)(mc_rows("SELECT COUNT(*) n FROM $tbl INNER JOIN Grids ON GrMatchNo={$px}MatchNo
            WHERE {$px}Tournament=$tid AND {$px}Event=$ev AND GrPhase=$p AND {$px}WinLose=1")[0]['n'] ?? 0);
        if ($done > 0) {
            if ($team) {
                moveToNextPhaseLoosersTeam([$n['parent'] . '@' . $p], $tid);
            } else {
                moveToNextPhaseLoosers([$n['parent'] . '@' . $p], $tid);
            }
        }
    }
}

/** Removes every placement event under a mother event (Ianseo's deleteEvent, children included). */
function mc_remove(int $tid, int $team, string $rootCode): array
{
    require_once 'Common/Lib/Fun_Phases.inc.php';
    $gone = [];
    foreach (mc_events($tid, $team) as $e) {
        if ($e['parent'] === $rootCode && !$e['winnerBranch']) {
            $gone = array_merge($gone, deleteEvent($e['code'], $team, $tid));
        }
    }
    return $gone;
}
