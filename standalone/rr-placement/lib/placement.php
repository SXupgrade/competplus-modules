<?php
/**
 * Placement des poules — reads a round robin's first level and writes a chosen seed order into it.
 *
 * Ianseo draws the groups itself (Round robin › Affectation de groupe): each place of level 1 waits
 * for "the n-th of the qualification" (RoundRobinParticipants.RrPartSourceRank, with
 * RrPartSourceLevel=0 and RrPartSourceGroup=0). Ianseo's "Affecter" fills these places from
 * Teams.TeRank / Individuals.IndRank. This module fills them from an order the organizer gives:
 * seed n takes the place of qualification rank n. Groups, places, rounds and targets stay Ianseo's.
 *
 * The write is Ianseo's own (AbsRobin-action.php, D1 2026 play-off/play-down): participant of the
 * place, then the athlete of every match of that place through RoundRobinGrids.
 */

const RRP_MODULE = 'RrPlacement';

function rrp_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function rrp_csrf_token(): string
{
    if (empty($_SESSION['rrp_csrf'])) {
        $_SESSION['rrp_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['rrp_csrf'];
}

function rrp_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

function rrp_one(string $sql): ?array
{
    $rows = rrp_rows($sql);
    return $rows[0] ?? null;
}

/* ---------- pure helpers (tested without a database, see tests/check.sh) ---------- */

/** Lower case, no accents, apostrophes and punctuation as spaces, single spaces. */
function rrp_norm(string $s): string
{
    $s = trim($s);
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if (is_string($t) && $t !== '') {
            $s = $t;
        }
    }
    $s = strtolower($s);
    $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
    return trim((string)$s);
}

function rrp_key(int $id, int $sub): string
{
    return $id . '-' . $sub;
}

/** [id, sub] from "12-0", or null. */
function rrp_split_key(string $key): ?array
{
    if (!preg_match('/^(\d+)-(\d+)$/', $key, $m)) {
        return null;
    }
    return [(int)$m[1], (int)$m[2]];
}

/**
 * Reads a list pasted from a spreadsheet: one competitor per line, an optional rank first, then a
 * club code / licence and/or a name, separated by tabs, semicolons or spaces.
 * $pool: items with key, code, name (and optional licence). $current: the order to keep for
 * everything the list does not name. Returns the new order (keys), how many lines were
 * recognised and the lines that were not.
 */
function rrp_parse_paste(string $text, array $pool, array $current): array
{
    $byCode = [];
    $byName = [];
    foreach ($pool as $p) {
        foreach ([$p['code'] ?? '', $p['licence'] ?? ''] as $c) {
            $c = strtoupper(trim((string)$c));
            if ($c !== '') {
                $byCode[$c][] = $p['key'];
            }
        }
        $n = rrp_norm((string)($p['name'] ?? ''));
        if ($n !== '') {
            $byName[$n][] = $p['key'];
        }
    }
    $used = [];
    $wanted = []; // [rank, key]
    $unknown = [];
    $lineNo = 0;
    foreach (preg_split('/\R/u', $text) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $lineNo++;
        $rank = $lineNo;
        $rest = $line;
        if (preg_match('/^(\d{1,3})(?:[.)°]|e|er|ème)?(?:[\t;,]+|\s+)(.+)$/u', $line, $m)) {
            $rank = (int)$m[1];
            $rest = trim($m[2]);
        }
        $tokens = preg_split('/[\t;,]+|\s+/u', $rest, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $found = null;
        // 1. a code or licence anywhere on the line
        foreach ($tokens as $tok) {
            $t = strtoupper(trim($tok, " \t\"'"));
            foreach ($byCode[$t] ?? [] as $k) {
                if (!isset($used[$k])) {
                    $found = $k;
                    break 2;
                }
            }
        }
        // 2. the name: exact, then contained in the line (longest name first)
        if ($found === null) {
            $nr = rrp_norm($rest);
            foreach ($byName[$nr] ?? [] as $k) {
                if (!isset($used[$k])) {
                    $found = $k;
                    break;
                }
            }
            if ($found === null && $nr !== '') {
                $names = array_keys($byName);
                usort($names, fn($a, $b) => strlen($b) <=> strlen($a));
                foreach ($names as $n) {
                    if (strlen($n) >= 4 && strpos(' ' . $nr . ' ', ' ' . $n . ' ') !== false) {
                        foreach ($byName[$n] as $k) {
                            if (!isset($used[$k])) {
                                $found = $k;
                                break 2;
                            }
                        }
                    }
                }
            }
        }
        if ($found === null) {
            $unknown[] = $line;
            continue;
        }
        $used[$found] = true;
        $wanted[] = [$rank, $found];
    }

    $size = count($current);
    $order = array_fill(0, $size, null);
    $overflow = [];
    usort($wanted, fn($a, $b) => $a[0] <=> $b[0]);
    foreach ($wanted as [$rank, $key]) {
        $i = $rank - 1;
        if ($i >= 0 && $i < $size && $order[$i] === null) {
            $order[$i] = $key;
        } else {
            $overflow[] = $key;
        }
    }
    $rest = array_values(array_filter($current, fn($k) => !isset($used[$k])));
    $fill = array_merge($rest, $overflow); // a rank beyond the list goes last
    foreach ($order as $i => $k) {
        if ($k === null) {
            $order[$i] = array_shift($fill);
        }
    }
    $order = array_values(array_filter($order, fn($k) => $k !== null));
    foreach ($fill as $k) {
        $order[] = $k;
    }
    return ['order' => $order, 'matched' => count($wanted), 'unknown' => $unknown];
}

/** Which key each place gets: place sourceRank n takes $order[n-1] (or nobody). */
function rrp_mapping(array $slots, array $order): array
{
    $map = [];
    foreach ($slots as $s) {
        $n = (int)$s['rank'];
        $map[$n] = $order[$n - 1] ?? '';
    }
    ksort($map);
    return $map;
}

/* ---------- reading Ianseo ---------- */

/** Round robin events whose first level is filled from the qualification. */
function rrp_events(int $tid): array
{
    $rows = rrp_rows('SELECT RrPartTeam AS team, RrPartEvent AS code, COUNT(*) AS places,
            COALESCE(EvEventName, RrPartEvent) AS name, COALESCE(EvProgr, 0) AS progr
        FROM RoundRobinParticipants
        LEFT JOIN Events ON EvTournament=RrPartTournament AND EvCode=RrPartEvent AND EvTeamEvent=RrPartTeam
        WHERE RrPartTournament=' . $tid . ' AND RrPartLevel=1 AND RrPartSourceLevel=0 AND RrPartSourceGroup=0 AND RrPartSourceRank>0
        GROUP BY RrPartTeam, RrPartEvent, EvEventName, EvProgr
        ORDER BY RrPartTeam DESC, progr, RrPartEvent');
    return array_map(fn($r) => [
        'team' => (int)$r['team'], 'code' => (string)$r['code'], 'name' => (string)$r['name'], 'places' => (int)$r['places'],
    ], $rows);
}

function rrp_event_known(int $tid, int $team, string $ev): bool
{
    foreach (rrp_events($tid) as $e) {
        if ($e['team'] === $team && $e['code'] === $ev) {
            return true;
        }
    }
    return false;
}

/** Places of level 1, with the group they belong to and their current occupant. */
function rrp_slots(int $tid, int $team, string $ev): array
{
    $rows = rrp_rows('SELECT RrPartGroup AS grp, RrPartDestItem AS item, RrPartSourceRank AS rnk,
            RrPartParticipant AS part, RrPartSubTeam AS sub, COALESCE(RrGrName, \'\') AS gname
        FROM RoundRobinParticipants
        LEFT JOIN RoundRobinGroup ON RrGrTournament=RrPartTournament AND RrGrTeam=RrPartTeam AND RrGrEvent=RrPartEvent AND RrGrLevel=RrPartLevel AND RrGrGroup=RrPartGroup
        WHERE RrPartTournament=' . $tid . ' AND RrPartTeam=' . $team . ' AND RrPartEvent=' . StrSafe_DB($ev) . '
          AND RrPartLevel=1 AND RrPartSourceLevel=0 AND RrPartSourceGroup=0 AND RrPartSourceRank>0
        ORDER BY RrPartGroup, RrPartDestItem');
    return array_map(fn($r) => [
        'group' => (int)$r['grp'], 'groupName' => (string)$r['gname'], 'item' => (int)$r['item'], 'rank' => (int)$r['rnk'],
        'current' => (int)$r['part'] ? rrp_key((int)$r['part'], (int)$r['sub']) : '',
    ], $rows);
}

/** Level-1 information: number of groups, of rounds, and the first round's pairings by place. */
function rrp_level(int $tid, int $team, string $ev): array
{
    $lev = rrp_one('SELECT RrLevName AS name, RrLevGroups AS groups, RrLevGroupArchers AS size FROM RoundRobinLevel
        WHERE RrLevTournament=' . $tid . ' AND RrLevTeam=' . $team . ' AND RrLevEvent=' . StrSafe_DB($ev) . ' AND RrLevLevel=1') ?? [];
    $rounds = rrp_one('SELECT MAX(RrGridRound) AS n FROM RoundRobinGrids WHERE RrGridTournament=' . $tid . ' AND RrGridTeam=' . $team
        . ' AND RrGridEvent=' . StrSafe_DB($ev) . ' AND RrGridLevel=1');
    $pairs = [];
    $rows = rrp_rows('SELECT a.RrGridGroup AS grp, a.RrGridItem AS i1, b.RrGridItem AS i2
        FROM RoundRobinGrids a
        INNER JOIN RoundRobinGrids b ON b.RrGridTournament=a.RrGridTournament AND b.RrGridTeam=a.RrGridTeam AND b.RrGridEvent=a.RrGridEvent
            AND b.RrGridLevel=a.RrGridLevel AND b.RrGridGroup=a.RrGridGroup AND b.RrGridRound=a.RrGridRound AND b.RrGridMatchno=a.RrGridMatchno+1
        WHERE a.RrGridTournament=' . $tid . ' AND a.RrGridTeam=' . $team . ' AND a.RrGridEvent=' . StrSafe_DB($ev) . '
          AND a.RrGridLevel=1 AND a.RrGridRound=1 AND a.RrGridMatchno%2=0
        ORDER BY a.RrGridGroup, a.RrGridMatchno');
    foreach ($rows as $r) {
        $pairs[(int)$r['grp']][] = [(int)$r['i1'], (int)$r['i2']];
    }
    return [
        'name' => (string)($lev['name'] ?? ''),
        'groups' => (int)($lev['groups'] ?? 0),
        'size' => (int)($lev['size'] ?? 0),
        'rounds' => (int)($rounds['n'] ?? 0),
        'firstRound' => $pairs,
    ];
}

/**
 * Who can be placed: teams formed by Ianseo for the event (Teams, TeFinEvent=1), or the archers of
 * an individual event (Individuals), with their qualification rank (0 = no rank yet).
 */
function rrp_pool(int $tid, int $team, string $ev): array
{
    if ($team) {
        $rows = rrp_rows('SELECT TeCoId AS id, TeSubTeam AS sub, TeRank AS rnk, CoCode AS code, CoName AS name, \'\' AS licence, \'\' AS club
            FROM Teams INNER JOIN Countries ON CoId=TeCoId AND CoTournament=TeTournament
            WHERE TeTournament=' . $tid . ' AND TeFinEvent=1 AND TeEvent=' . StrSafe_DB($ev));
    } else {
        $rows = rrp_rows('SELECT IndId AS id, 0 AS sub, IndRank AS rnk, CoCode AS code,
                CONCAT(UPPER(EnName), \' \', EnFirstName) AS name, EnCode AS licence, CoName AS club
            FROM Individuals INNER JOIN Entries ON EnId=IndId AND EnTournament=IndTournament
            LEFT JOIN Countries ON CoId=EnCountry AND CoTournament=EnTournament
            WHERE IndTournament=' . $tid . ' AND IndEvent=' . StrSafe_DB($ev));
    }
    $out = [];
    foreach ($rows as $r) {
        $sub = (int)$r['sub'];
        $name = (string)$r['name'];
        if ($team && $sub > 0) {
            $name .= ' (' . ($sub + 1) . ')';
        }
        $key = rrp_key((int)$r['id'], $sub);
        $out[$key] = [
            'key' => $key, 'code' => (string)$r['code'], 'name' => $name, 'licence' => (string)$r['licence'],
            'club' => (string)$r['club'], 'qual' => (int)$r['rnk'], 'formed' => true,
        ];
    }
    return $out;
}

/** Order Ianseo would use: qualification rank, then the competitors without a rank, by name. */
function rrp_ianseo_order(array $pool): array
{
    $items = array_values($pool);
    usort($items, function ($a, $b) {
        $ra = $a['qual'] > 0 ? $a['qual'] : PHP_INT_MAX;
        $rb = $b['qual'] > 0 ? $b['qual'] : PHP_INT_MAX;
        return $ra <=> $rb ?: strcmp(rrp_norm($a['name']), rrp_norm($b['name']));
    });
    return array_map(fn($p) => $p['key'], $items);
}

/** Matches of level 1 that already hold something (score, arrows, status, signature, IRM). */
function rrp_started(int $tid, int $team, string $ev): array
{
    $rows = rrp_rows('SELECT RrMatchGroup AS grp, RrMatchRound AS rnd, COUNT(*) AS n FROM RoundRobinMatches
        WHERE RrMatchTournament=' . $tid . ' AND RrMatchTeam=' . $team . ' AND RrMatchEvent=' . StrSafe_DB($ev) . ' AND RrMatchLevel=1
          AND (RrMatchScore<>0 OR RrMatchSetScore<>0 OR TRIM(RrMatchArrowstring)<>\'\' OR TRIM(RrMatchTiebreak)<>\'\'
               OR RrMatchStatus<>0 OR RrMatchConfirmed<>0 OR RrMatchIrmType<>0 OR TRIM(RrMatchSetPoints)<>\'\')
        GROUP BY RrMatchGroup, RrMatchRound ORDER BY RrMatchGroup, RrMatchRound');
    $points = rrp_one('SELECT COUNT(*) AS n FROM RoundRobinParticipants WHERE RrPartTournament=' . $tid . ' AND RrPartTeam=' . $team
        . ' AND RrPartEvent=' . StrSafe_DB($ev) . ' AND RrPartLevel=1 AND (RrPartPoints<>0 OR RrPartGroupRank<>0 OR RrPartLevelRank<>0)');
    return [
        'matches' => array_sum(array_map(fn($r) => (int)$r['n'], $rows)),
        'rounds' => array_map(fn($r) => ['group' => (int)$r['grp'], 'round' => (int)$r['rnd'], 'matches' => (int)$r['n']], $rows),
        'ranked' => (int)($points['n'] ?? 0),
    ];
}

/* ---------- the organizer's saved order ---------- */

function rrp_saved(int $tid, int $team, string $ev): array
{
    $row = rrp_one('SELECT MpValue FROM ModulesParameters WHERE MpModule=' . StrSafe_DB(RRP_MODULE)
        . ' AND MpParameter=' . StrSafe_DB('order.' . $team . '.' . $ev) . ' AND MpTournament=' . $tid);
    $data = $row ? json_decode((string)$row['MpValue'], true) : null;
    return is_array($data) ? $data : [];
}

function rrp_save(int $tid, int $team, string $ev, array $data): void
{
    safe_w_sql('REPLACE INTO ModulesParameters (MpModule, MpParameter, MpTournament, MpValue) VALUES ('
        . StrSafe_DB(RRP_MODULE) . ', ' . StrSafe_DB('order.' . $team . '.' . $ev) . ', ' . $tid . ', '
        . StrSafe_DB(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ')');
}

/**
 * Keeps only known keys, once each, and appends the competitors the order forgot. An empty key is
 * a place left empty on purpose (a bye) and keeps its position; trailing empty places are dropped.
 */
function rrp_clean_order(array $order, array $known, array $fallback): array
{
    $out = [];
    foreach ($order as $k) {
        $k = (string)$k;
        if ($k === '') {
            $out[] = '';
        } elseif (isset($known[$k]) && !in_array($k, $out, true)) {
            $out[] = $k;
        }
    }
    while ($out && end($out) === '') {
        array_pop($out);
    }
    foreach ($fallback as $k) {
        if (!in_array($k, $out, true)) {
            $out[] = $k;
        }
    }
    return $out;
}

/** Everything the screen needs for one event. */
function rrp_event_state(int $tid, int $team, string $ev): array
{
    $slots = rrp_slots($tid, $team, $ev);
    $pool = rrp_pool($tid, $team, $ev);
    // someone placed by Ianseo but not (or no longer) in the formed teams: keep them visible
    foreach ($slots as $s) {
        if ($s['current'] !== '' && !isset($pool[$s['current']])) {
            [$id, $sub] = rrp_split_key($s['current']);
            $pool[$s['current']] = rrp_unformed($tid, $team, $id, $sub);
        }
    }
    $ianseo = rrp_ianseo_order($pool);
    $current = [];
    foreach ($slots as $s) {
        if ($s['current'] !== '') {
            $current[$s['rank']] = $s['current'];
        }
    }
    ksort($current);
    $saved = rrp_saved($tid, $team, $ev);
    // the order on screen: saved one, else what is placed now (by seed), else Ianseo's
    if (!empty($saved['order'])) {
        $base = $saved['order'];
    } elseif ($current) {
        $base = array_values($current);
    } else {
        $base = $ianseo;
    }
    $order = rrp_clean_order($base, $pool, $ianseo);

    $drift = null;
    if (!empty($saved['applied']) && is_array($saved['applied'])) {
        $applied = [];
        foreach ($saved['applied'] as $rank => $k) {
            $applied[(int)$rank] = (string)$k;
        }
        $now = [];
        foreach ($slots as $s) {
            $now[$s['rank']] = $s['current'];
        }
        $diff = 0;
        foreach ($now as $rank => $k) {
            if (($applied[$rank] ?? '') !== $k) {
                $diff++;
            }
        }
        if ($diff) {
            $byQual = true;
            foreach ($now as $rank => $k) {
                if ($k !== '' && (($pool[$k]['qual'] ?? 0) !== $rank)) {
                    $byQual = false;
                    break;
                }
            }
            $drift = ['places' => $diff, 'byIanseo' => $byQual, 'appliedAt' => (string)($saved['appliedAt'] ?? '')];
        }
    }
    $hasQual = false;
    foreach ($pool as $p) {
        if ($p['qual'] > 0) {
            $hasQual = true;
            break;
        }
    }
    $flag = rrp_one('SELECT EvE1ShootOff AS so FROM Events WHERE EvTournament=' . $tid . ' AND EvTeamEvent=' . $team . ' AND EvCode=' . StrSafe_DB($ev));
    return [
        'team' => $team,
        'code' => $ev,
        'level' => rrp_level($tid, $team, $ev),
        'slots' => $slots,
        'pool' => array_values($pool),
        'order' => $order,
        'ianseo' => $ianseo,
        'hasQual' => $hasQual,
        'current' => $current,
        'saved' => ['at' => (string)($saved['savedAt'] ?? ''), 'appliedAt' => (string)($saved['appliedAt'] ?? '')],
        'drift' => $drift,
        'started' => rrp_started($tid, $team, $ev),
        'assigned' => (int)($flag['so'] ?? 0) === 1,
    ];
}

function rrp_unformed(int $tid, int $team, int $id, int $sub): array
{
    if ($team) {
        $r = rrp_one('SELECT CoCode AS code, CoName AS name FROM Countries WHERE CoTournament=' . $tid . ' AND CoId=' . $id) ?? [];
        $name = (string)($r['name'] ?? ('#' . $id)) . ($sub > 0 ? ' (' . ($sub + 1) . ')' : '');
        return ['key' => rrp_key($id, $sub), 'code' => (string)($r['code'] ?? ''), 'name' => $name, 'licence' => '', 'club' => '', 'qual' => 0, 'formed' => false];
    }
    $r = rrp_one('SELECT CONCAT(UPPER(EnName), \' \', EnFirstName) AS name, EnCode AS licence, CoCode AS code, CoName AS club FROM Entries
        LEFT JOIN Countries ON CoId=EnCountry AND CoTournament=EnTournament WHERE EnTournament=' . $tid . ' AND EnId=' . $id) ?? [];
    return ['key' => rrp_key($id, 0), 'code' => (string)($r['code'] ?? ''), 'name' => (string)($r['name'] ?? ('#' . $id)),
        'licence' => (string)($r['licence'] ?? ''), 'club' => (string)($r['club'] ?? ''), 'qual' => 0, 'formed' => false];
}

/* ---------- writing ---------- */

/**
 * Writes $order into level 1. Refused once a match of the level has started. Saves the order and
 * what was written, so that a later "Affecter" in Ianseo can be noticed and undone.
 */
function rrp_apply(int $tid, int $team, string $ev, array $order, string $user = ''): array
{
    $state = rrp_event_state($tid, $team, $ev);
    if ($state['started']['matches'] || $state['started']['ranked']) {
        throw new RuntimeException('Des rencontres de ce niveau ont déjà des scores : le placement ne peut plus changer.');
    }
    $known = [];
    foreach ($state['pool'] as $p) {
        $known[$p['key']] = $p;
    }
    foreach ($order as $k) {
        if ((string)$k !== '' && !isset($known[(string)$k])) {
            throw new InvalidArgumentException('Une équipe ou un archer de la liste n’est plus dans cette épreuve : rechargez la page.');
        }
    }
    $order = rrp_clean_order($order, $known, []);
    $map = rrp_mapping($state['slots'], $order);
    $where = 'RrPartTournament=' . $tid . ' AND RrPartTeam=' . $team . ' AND RrPartEvent=' . StrSafe_DB($ev)
        . ' AND RrPartLevel=1 AND RrPartSourceLevel=0 AND RrPartSourceGroup=0';
    foreach ($map as $rank => $key) {
        [$id, $sub] = $key !== '' ? rrp_split_key($key) : [0, 0];
        safe_w_sql('UPDATE RoundRobinParticipants SET RrPartParticipant=' . (int)$id . ', RrPartSubTeam=' . (int)$sub
            . ', RrPartDateTime=NOW() WHERE ' . $where . ' AND RrPartSourceRank=' . (int)$rank);
    }
    // athletes of the matches, through the grid (as Ianseo does)
    safe_w_sql('UPDATE RoundRobinParticipants
        INNER JOIN RoundRobinGrids ON RrGridTournament=RrPartTournament AND RrGridEvent=RrPartEvent AND RrGridTeam=RrPartTeam AND RrGridLevel=RrPartLevel AND RrGridGroup=RrPartGroup AND RrGridItem=RrPartDestItem
        INNER JOIN RoundRobinMatches ON RrMatchTournament=RrGridTournament AND RrMatchTeam=RrGridTeam AND RrMatchEvent=RrGridEvent AND RrMatchLevel=RrGridLevel AND RrMatchGroup=RrGridGroup AND RrMatchRound=RrGridRound AND RrMatchMatchNo=RrGridMatchno
        SET RrMatchAthlete=RrPartParticipant, RrMatchSubTeam=RrPartSubTeam
        WHERE ' . $where);
    rrp_set_byes($tid, $team, $ev);
    // Ianseo enters the scores of a round robin only once its first level is assigned
    safe_w_sql('UPDATE Events SET EvE1ShootOff=1 WHERE EvTournament=' . $tid . ' AND EvTeamEvent=' . $team . ' AND EvCode=' . StrSafe_DB($ev));
    if (function_exists('set_qual_session_flags')) {
        set_qual_session_flags();
    }
    $now = date('Y-m-d H:i:s');
    rrp_save($tid, $team, $ev, [
        'order' => $order,
        'savedAt' => $now,
        'applied' => $map,
        'appliedAt' => $now,
        'by' => $user,
    ]);
    return ['placed' => count(array_filter($map, fn($k) => $k !== '')), 'places' => count($map)];
}

/** A place with nobody in front of it is a bye: as Ianseo, the present side wins the match. */
function rrp_set_byes(int $tid, int $team, string $ev): void
{
    $base = 'RrMatchTournament=' . $tid . ' AND RrMatchTeam=' . $team . ' AND RrMatchEvent=' . StrSafe_DB($ev) . ' AND RrMatchLevel=1';
    safe_w_sql('UPDATE RoundRobinMatches SET RrMatchTie=0, RrMatchWinLose=0 WHERE ' . $base);
    $rows = rrp_rows('SELECT r1.RrMatchGroup AS grp, r1.RrMatchRound AS rnd, r1.RrMatchMatchNo AS m1, r1.RrMatchAthlete AS a1,
            r2.RrMatchMatchNo AS m2, r2.RrMatchAthlete AS a2
        FROM RoundRobinMatches r1
        INNER JOIN RoundRobinMatches r2 ON r2.RrMatchTournament=r1.RrMatchTournament AND r2.RrMatchTeam=r1.RrMatchTeam AND r2.RrMatchEvent=r1.RrMatchEvent
            AND r2.RrMatchLevel=r1.RrMatchLevel AND r2.RrMatchGroup=r1.RrMatchGroup AND r2.RrMatchRound=r1.RrMatchRound AND r2.RrMatchMatchNo=r1.RrMatchMatchNo+1
        WHERE r1.RrMatchMatchNo%2=0 AND (r1.RrMatchAthlete=0 OR r2.RrMatchAthlete=0)
          AND r1.RrMatchTournament=' . $tid . ' AND r1.RrMatchTeam=' . $team . ' AND r1.RrMatchLevel=1 AND r1.RrMatchEvent=' . StrSafe_DB($ev));
    foreach ($rows as $r) {
        $m = (int)$r['a1'] ? (int)$r['m1'] : ((int)$r['a2'] ? (int)$r['m2'] : null);
        if ($m !== null) {
            safe_w_sql('UPDATE RoundRobinMatches SET RrMatchTie=2, RrMatchWinLose=1 WHERE ' . $base
                . ' AND RrMatchGroup=' . (int)$r['grp'] . ' AND RrMatchRound=' . (int)$r['rnd'] . ' AND RrMatchMatchNo=' . $m);
        }
    }
}

/** Keeps an order without writing it to the groups. */
function rrp_store_order(int $tid, int $team, string $ev, array $order): void
{
    $state = rrp_event_state($tid, $team, $ev);
    $known = [];
    foreach ($state['pool'] as $p) {
        $known[$p['key']] = true;
    }
    $saved = rrp_saved($tid, $team, $ev);
    $saved['order'] = rrp_clean_order($order, $known, []);
    $saved['savedAt'] = date('Y-m-d H:i:s');
    rrp_save($tid, $team, $ev, $saved);
}
