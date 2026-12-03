<?php
/**
 * Équipes — team events the organizer configures (EventClass + Events with EvTeamEvent=1), the teams
 * Ianseo sees in them, and the archer flags that put archers in those teams.
 *
 * How Ianseo forms a team for such an event (Qualification/Fun_Qualification.local.inc.php,
 * MakeTeamEligibles, and Common/Rank/Obj_Rank_AbsTeam_calc.php):
 * - eligible archers: EnAthlete=1, EnStatus<=1, the event's flag ("Épreuve par Équipe" EnTeamFEvent, or
 *   "Épreuve Équipe Mixte" EnTeamMixEvent for a mixed event), a division/class (subclass) listed in the
 *   event's rules (EventClass), and a non-empty team field chosen by EvTeamCreationMode
 *   (0: club 2 if set else club, 1: club, 2: club 2, 3: club 3);
 * - one team per team field value and team number (EnSubTeam);
 * - each rule group (EcTeamEvent) needs EcNumber archers, or the team is dropped (no partial team);
 * - the team score is the best EcNumber qualification scores of each group; the others do not count.
 * The module computes the same thing to show it, then lets Ianseo write it (MakeTeamsAbs).
 *
 * Class × division teams Ianseo builds without configuration (TeFinEvent=0) are left aside on purpose.
 */

const EQ_MODULE = 'Equipes';

function eq_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function eq_csrf_token(): string
{
    if (empty($_SESSION['eq_csrf'])) {
        $_SESSION['eq_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['eq_csrf'];
}

function eq_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

function eq_one(string $sql): ?array
{
    $rows = eq_rows($sql);
    return $rows[0] ?? null;
}

function eq_param_get(string $param, int $tid): array
{
    $row = eq_one('SELECT MpValue FROM ModulesParameters WHERE MpModule=' . StrSafe_DB(EQ_MODULE) . ' AND MpParameter=' . StrSafe_DB($param) . ' AND MpTournament=' . $tid);
    $data = $row ? json_decode((string)$row['MpValue'], true) : null;
    return is_array($data) ? $data : [];
}

function eq_param_set(string $param, int $tid, ?array $value): void
{
    if ($value === null) {
        safe_w_sql('DELETE FROM ModulesParameters WHERE MpModule=' . StrSafe_DB(EQ_MODULE) . ' AND MpParameter=' . StrSafe_DB($param) . ' AND MpTournament=' . $tid);
        return;
    }
    safe_w_sql('REPLACE INTO ModulesParameters (MpModule, MpParameter, MpTournament, MpValue) VALUES ('
        . StrSafe_DB(EQ_MODULE) . ', ' . StrSafe_DB($param) . ', ' . $tid . ', '
        . StrSafe_DB(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ')');
}

/* ---------- pure rules (tested without a database, see tests/check.sh) ---------- */

/**
 * Second shoots, as the FFTA "Vérification des Participants": for one licence in one division × class,
 * only the lowest session is the first shoot; later ones are other shoots. Entries without a licence
 * are never second shoots. $entries: id, licence, div, cls, session. Returns [id => first session].
 */
function eq_second_shoots(array $entries): array
{
    $first = [];
    foreach ($entries as $e) {
        if (trim((string)$e['licence']) === '') {
            continue;
        }
        $k = $e['licence'] . '|' . $e['div'] . '|' . $e['cls'];
        $s = (int)$e['session'];
        if ($s > 0 && (!isset($first[$k]) || $s < $first[$k])) {
            $first[$k] = $s;
        }
    }
    $out = [];
    foreach ($entries as $e) {
        if (trim((string)$e['licence']) === '') {
            continue;
        }
        $k = $e['licence'] . '|' . $e['div'] . '|' . $e['cls'];
        if (isset($first[$k]) && (int)$e['session'] > $first[$k]) {
            $out[(int)$e['id']] = $first[$k];
        }
    }
    return $out;
}

/** Team field value of an entry for a creation mode (Ianseo's ifSqlForCountry). */
function eq_team_field(int $mode, array $e): int
{
    switch ($mode) {
        case 1: return (int)$e['c1'];
        case 2: return (int)$e['c2'];
        case 3: return (int)$e['c3'];
        default: return (int)$e['c2'] ?: (int)$e['c1'];
    }
}

/** Rule group (EcTeamEvent) an entry falls in, or 0. $groups: [teamEvent => ['n'=>, 'profiles'=>[div|cls|sub]]]. */
function eq_group_of(array $groups, array $e): int
{
    foreach ($groups as $g => $def) {
        foreach ($def['profiles'] as $p) {
            [$d, $c, $s] = array_pad(explode('|', $p), 3, '');
            if ($d === $e['div'] && $c === $e['cls'] && ($s === '' || $s === (string)($e['sub'] ?? ''))) {
                return (int)$g;
            }
        }
    }
    return 0;
}

/**
 * Teams Ianseo sees in one event. $event: mode, mixed, groups. $entries: id, name, licence, div, cls,
 * sub, status, c1, c2, c3, subteam, fe, mx, score, gold, xnine, hits. $seconds: ids of second shoots
 * (they are shown but never eligible in this module's view). Returns teams keyed "coid-subteam":
 * members (with group and counted), total, gold, xnine, complete.
 */
function eq_teams(array $event, array $entries, array $seconds = []): array
{
    $flag = !empty($event['mixed']) ? 'mx' : 'fe';
    $teams = [];
    foreach ($entries as $e) {
        if ((int)$e['status'] > 1 || empty($e[$flag])) {
            continue;
        }
        $co = eq_team_field((int)$event['mode'], $e);
        $g = eq_group_of($event['groups'], $e);
        if (!$co || !$g) {
            continue;
        }
        $key = $co . '-' . (int)$e['subteam'];
        if (!isset($teams[$key])) {
            $teams[$key] = ['co' => $co, 'subteam' => (int)$e['subteam'], 'members' => []];
        }
        $teams[$key]['members'][] = $e + ['group' => $g, 'second' => isset($seconds[(int)$e['id']])];
    }
    foreach ($teams as &$t) {
        usort($t['members'], fn($a, $b) => [$b['score'], $b['gold'], $b['xnine'], $b['hits'], $a['id']] <=> [$a['score'], $a['gold'], $a['xnine'], $a['hits'], $b['id']]);
        $taken = [];
        $have = [];
        $t['total'] = $t['gold'] = $t['xnine'] = 0;
        foreach ($t['members'] as &$m) {
            $g = $m['group'];
            $have[$g] = ($have[$g] ?? 0) + 1;
            $m['counted'] = false;
            if (($taken[$g] ?? 0) < (int)$event['groups'][$g]['n'] && ((int)$m['score'] !== 0 || (int)$m['hits'] !== 0)) {
                $taken[$g] = ($taken[$g] ?? 0) + 1;
                $m['counted'] = true;
                $t['total'] += (int)$m['score'];
                $t['gold'] += (int)$m['gold'];
                $t['xnine'] += (int)$m['xnine'];
            }
        }
        unset($m);
        $t['complete'] = true;
        $t['missing'] = 0;
        foreach ($event['groups'] as $g => $def) {
            if (($have[$g] ?? 0) < (int)$def['n']) {
                $t['complete'] = false;
                $t['missing'] += (int)$def['n'] - ($have[$g] ?? 0);
            }
        }
    }
    unset($t);
    return $teams;
}

/** Complete teams first, by total, 10s, 9s; equal values share a rank. Incomplete teams get rank 0. */
function eq_rank(array $teams): array
{
    $list = array_values($teams);
    usort($list, fn($a, $b) => [(int)$b['complete'], $b['total'], $b['gold'], $b['xnine']] <=> [(int)$a['complete'], $a['total'], $a['gold'], $a['xnine']]);
    $rank = 0;
    $prev = null;
    foreach ($list as $i => &$t) {
        if (!$t['complete']) {
            $t['rank'] = 0;
            continue;
        }
        $sig = $t['total'] . '|' . $t['gold'] . '|' . $t['xnine'];
        if ($sig !== $prev) {
            $rank = $i + 1;
        }
        $prev = $sig;
        $t['rank'] = $rank;
    }
    unset($t);
    return $list;
}

/** Splits wizard profiles "DIV|CLS" into Ianseo rule groups. Mixed: women group 1, men group 2. */
function eq_rule_groups(array $profiles, bool $mixed, int $n, array $classSex): array
{
    if (!$mixed) {
        return [1 => ['n' => $n, 'profiles' => array_values($profiles)]];
    }
    $w = $m = [];
    foreach ($profiles as $p) {
        $cls = explode('|', $p)[1] ?? '';
        $sex = $classSex[$cls] ?? -1;
        if ($sex === 1) {
            $w[] = $p;
        } elseif ($sex === 0) {
            $m[] = $p;
        } else {
            throw new InvalidArgumentException('La classe ' . $cls . ' n’est ni femme ni homme : elle ne peut pas entrer dans une épreuve mixte.');
        }
    }
    if (!$w || !$m) {
        throw new InvalidArgumentException('Une épreuve mixte demande au moins un profil femme et un profil homme.');
    }
    $half = intdiv($n, 2);
    return [1 => ['n' => $half, 'profiles' => $w], 2 => ['n' => $half, 'profiles' => $m]];
}

/* ---------- reading Ianseo ---------- */

/** Team events with their rules. */
function eq_events(int $tid): array
{
    $events = [];
    foreach (eq_rows('SELECT EvCode, EvEventName, EvMixedTeam, EvTeamCreationMode, EvPartialTeam, EvMultiTeam, EvProgr
            FROM Events WHERE EvTournament=' . $tid . ' AND EvTeamEvent=1 ORDER BY EvProgr, EvCode') as $r) {
        $events[$r['EvCode']] = [
            'code' => (string)$r['EvCode'], 'name' => (string)$r['EvEventName'], 'mixed' => (int)$r['EvMixedTeam'] === 1,
            'mode' => (int)$r['EvTeamCreationMode'], 'partial' => (int)$r['EvPartialTeam'] === 1, 'multi' => (int)$r['EvMultiTeam'] === 1,
            'groups' => [],
        ];
    }
    foreach (eq_rows('SELECT EcCode, EcTeamEvent, EcNumber, EcDivision, EcClass, EcSubClass FROM EventClass
            WHERE EcTournament=' . $tid . ' AND EcTeamEvent<>0 ORDER BY EcCode, EcTeamEvent, EcDivision, EcClass') as $r) {
        if (!isset($events[$r['EcCode']])) {
            continue;
        }
        $g = (int)$r['EcTeamEvent'];
        $events[$r['EcCode']]['groups'][$g]['n'] = (int)$r['EcNumber'];
        $events[$r['EcCode']]['groups'][$g]['profiles'][] = $r['EcDivision'] . '|' . $r['EcClass'] . '|' . $r['EcSubClass'];
    }
    foreach ($events as &$e) {
        $e['scores'] = array_sum(array_map(fn($g) => (int)$g['n'], $e['groups']));
    }
    unset($e);
    return $events;
}

/** Archers of the competition with their flags, team fields and qualification score. */
function eq_entries(int $tid): array
{
    $rows = eq_rows('SELECT EnId, EnCode, EnName, EnFirstName, EnDivision, EnClass, EnSubClass, EnStatus, EnCountry, EnCountry2, EnCountry3,
            EnSubTeam, EnTeamClEvent, EnTeamFEvent, EnTeamMixEvent, COALESCE(QuSession, 0) AS QuSession, COALESCE(QuScore, 0) AS QuScore,
            COALESCE(QuGold, 0) AS QuGold, COALESCE(QuXnine, 0) AS QuXnine, COALESCE(QuHits, 0) AS QuHits
        FROM Entries LEFT JOIN Qualifications ON QuId=EnId
        WHERE EnTournament=' . $tid . ' AND EnAthlete=1
        ORDER BY EnName, EnFirstName, QuSession');
    return array_map(fn($r) => [
        'id' => (int)$r['EnId'], 'licence' => (string)$r['EnCode'], 'name' => trim(mb_strtoupper((string)$r['EnName']) . ' ' . $r['EnFirstName']),
        'div' => (string)$r['EnDivision'], 'cls' => (string)$r['EnClass'], 'sub' => (string)$r['EnSubClass'], 'status' => (int)$r['EnStatus'],
        'c1' => (int)$r['EnCountry'], 'c2' => (int)$r['EnCountry2'], 'c3' => (int)$r['EnCountry3'], 'subteam' => (int)$r['EnSubTeam'],
        'cl' => (int)$r['EnTeamClEvent'], 'fe' => (int)$r['EnTeamFEvent'], 'mx' => (int)$r['EnTeamMixEvent'],
        'session' => (int)$r['QuSession'], 'score' => (int)$r['QuScore'], 'gold' => (int)$r['QuGold'], 'xnine' => (int)$r['QuXnine'], 'hits' => (int)$r['QuHits'],
    ], $rows);
}

function eq_countries(int $tid): array
{
    $out = [];
    foreach (eq_rows('SELECT CoId, CoCode, CoName FROM Countries WHERE CoTournament=' . $tid) as $r) {
        $out[(int)$r['CoId']] = ['id' => (int)$r['CoId'], 'code' => (string)$r['CoCode'], 'name' => (string)$r['CoName']];
    }
    return $out;
}

/** Divisions and classes an organizer can choose from, with the classes allowed per division. */
function eq_profiles(int $tid): array
{
    $divs = array_map(fn($r) => ['id' => (string)$r['DivId'], 'name' => (string)$r['DivDescription']],
        eq_rows('SELECT DivId, DivDescription FROM Divisions WHERE DivTournament=' . $tid . ' AND DivAthlete=1 ORDER BY DivViewOrder'));
    $classes = array_map(fn($r) => [
        'id' => (string)$r['ClId'], 'name' => (string)$r['ClDescription'], 'sex' => (int)$r['ClSex'],
        'divs' => trim((string)$r['ClDivisionsAllowed']) === '' ? [] : array_map('trim', explode(',', (string)$r['ClDivisionsAllowed'])),
    ], eq_rows('SELECT ClId, ClDescription, ClSex, ClDivisionsAllowed FROM Classes WHERE ClTournament=' . $tid . ' AND ClAthlete=1 ORDER BY ClViewOrder'));
    return ['divisions' => $divs, 'classes' => $classes];
}

/** Teams created by this module for an event (codes in club 2/3 that may still be empty). */
function eq_created(int $tid, string $ev): array
{
    return array_map('intval', eq_param_get('teams.' . $ev, $tid));
}

/** Ianseo's own teams for an event: [coid-subteam => [rank, score]]. */
function eq_ianseo_teams(int $tid, string $ev): array
{
    $out = [];
    foreach (eq_rows('SELECT TeCoId, TeSubTeam, TeRank, TeScore FROM Teams WHERE TeTournament=' . $tid . ' AND TeFinEvent=1 AND TeEvent=' . StrSafe_DB($ev)) as $r) {
        $out[$r['TeCoId'] . '-' . $r['TeSubTeam']] = ['rank' => (int)$r['TeRank'], 'score' => (int)$r['TeScore']];
    }
    return $out;
}

/** Matches of a team event that already have a score (then nothing changes any more). */
function eq_started(int $tid, ?string $ev = null): int
{
    $r = eq_one('SELECT COUNT(*) AS n FROM TeamFinals WHERE TfTournament=' . $tid . ($ev !== null ? ' AND TfEvent=' . StrSafe_DB($ev) : '')
        . " AND (TfScore<>0 OR TfSetScore<>0 OR TRIM(TfArrowstring)<>'')");
    return (int)($r['n'] ?? 0);
}

/** Everything the screen needs. */
function eq_state(int $tid): array
{
    $events = eq_events($tid);
    $entries = eq_entries($tid);
    $countries = eq_countries($tid);
    $seconds = eq_second_shoots($entries);
    $views = [];
    foreach ($events as $code => $ev) {
        $teams = eq_teams($ev, $entries, $seconds);
        foreach (eq_created($tid, $code) as $co) {
            if (isset($countries[$co]) && !isset($teams[$co . '-0'])) {
                $teams[$co . '-0'] = ['co' => $co, 'subteam' => 0, 'members' => [], 'total' => 0, 'gold' => 0, 'xnine' => 0, 'complete' => false, 'missing' => $ev['scores']];
            }
        }
        $ianseo = eq_ianseo_teams($tid, $code);
        $list = [];
        foreach (eq_rank($teams) as $t) {
            $key = $t['co'] . '-' . $t['subteam'];
            $list[] = [
                'key' => $key, 'co' => $t['co'], 'subteam' => $t['subteam'],
                'code' => $countries[$t['co']]['code'] ?? '', 'name' => ($countries[$t['co']]['name'] ?? ('#' . $t['co'])) . ($t['subteam'] > 1 ? ' (' . $t['subteam'] . ')' : ''),
                'members' => array_map(fn($m) => ['id' => $m['id'], 'counted' => $m['counted'], 'group' => $m['group']], $t['members']),
                'total' => $t['total'], 'gold' => $t['gold'], 'xnine' => $t['xnine'], 'complete' => $t['complete'], 'missing' => $t['missing'],
                'rank' => $t['rank'], 'inIanseo' => isset($ianseo[$key]), 'created' => in_array($t['co'], eq_created($tid, $code), true),
            ];
        }
        $ev['teams'] = $list;
        $ev['started'] = eq_started($tid, $code);
        $ev['ianseoTeams'] = count($ianseo);
        $views[] = $ev;
    }
    $keep = [];
    foreach ($entries as $e) {
        $keep[$e['c1']] = $keep[$e['c2']] = $keep[$e['c3']] = true;
    }
    foreach ($views as $ev) {
        foreach (eq_created($tid, $ev['code']) as $co) {
            $keep[$co] = true;
        }
    }
    return [
        'events' => $views,
        'entries' => array_map(fn($e) => $e + ['second' => $seconds[$e['id']] ?? 0], $entries),
        'countries' => array_values(array_filter($countries, fn($c) => isset($keep[$c['id']]))),
        'profiles' => eq_profiles($tid),
        'flags' => [
            'cl' => count(array_filter($entries, fn($e) => $e['cl'])),
            'fe' => count(array_filter($entries, fn($e) => $e['fe'])),
            'mx' => count(array_filter($entries, fn($e) => $e['mx'])),
        ],
        'started' => eq_started($tid),
    ];
}

/* ---------- writing ---------- */

/** Lets Ianseo rebuild its teams after flags or rules changed (as its Participants screen does). */
function eq_recalc(?string $ev = null): void
{
    require_once 'Qualification/Fun_Qualification.local.inc.php';
    require_once 'Common/Lib/Obj_RankFactory.php';
    if ($ev === null) {
        MakeTeams(null, null);
        MakeTeamsAbs();
    } else {
        MakeTeamsAbs(null, null, $ev);
    }
    if (function_exists('set_qual_session_flags')) {
        set_qual_session_flags();
    }
}

/** Creates a team event from the wizard: Events row (no finals) and its composition rules. */
function eq_create_event(int $tid, array $in): string
{
    $code = strtoupper(trim((string)($in['code'] ?? '')));
    $name = trim((string)($in['name'] ?? ''));
    $mixed = !empty($in['mixed']);
    $n = (int)($in['scores'] ?? 0);
    $field = (int)($in['field'] ?? 0);
    $profiles = array_values(array_unique(array_map('strval', (array)($in['profiles'] ?? []))));
    if (!preg_match('/^[A-Z0-9]{2,10}$/', $code)) {
        throw new InvalidArgumentException('Le code fait 2 à 10 lettres ou chiffres, sans espace.');
    }
    if (eq_one('SELECT EvCode FROM Events WHERE EvTournament=' . $tid . ' AND EvCode=' . StrSafe_DB($code))) {
        throw new InvalidArgumentException('Une épreuve ' . $code . ' existe déjà dans la compétition.');
    }
    if ($name === '' || mb_strlen($name) > 64) {
        throw new InvalidArgumentException('Donnez un nom à l’épreuve (64 caractères au plus).');
    }
    if ($n < 1 || $n > 12 || ($mixed && $n % 2)) {
        throw new InvalidArgumentException($mixed ? 'Une épreuve mixte compte un nombre pair de scores (2 à 12).' : 'Le nombre de scores va de 1 à 12.');
    }
    if (!in_array($field, [1, 2, 3], true)) {
        throw new InvalidArgumentException('Choisissez le champ qui forme les équipes.');
    }
    $prof = eq_profiles($tid);
    $valid = [];
    $classSex = [];
    foreach ($prof['classes'] as $c) {
        $classSex[$c['id']] = $c['sex'];
        foreach ($prof['divisions'] as $d) {
            if (!$c['divs'] || in_array($d['id'], $c['divs'], true)) {
                $valid[$d['id'] . '|' . $c['id']] = true;
            }
        }
    }
    if (!$profiles) {
        throw new InvalidArgumentException('Cochez au moins un profil (arme × classe).');
    }
    foreach ($profiles as $p) {
        if (!isset($valid[$p])) {
            throw new InvalidArgumentException('Profil inconnu dans cette compétition : ' . str_replace('|', ' ', $p) . '.');
        }
    }
    $groups = eq_rule_groups($profiles, $mixed, $n, $classSex);

    // defaults like Ianseo's "Gestion des Épreuves", copied from an individual event when there is one
    $tour = eq_one('SELECT ToGoldsChars, ToGolds, ToXNineChars, ToXNine FROM Tournament WHERE ToId=' . $tid);
    $model = eq_one('SELECT EvFinalTargetType, EvTargetSize, EvDistance FROM Events WHERE EvTournament=' . $tid . ' ORDER BY EvTeamEvent, EvProgr LIMIT 1')
        ?? ['EvFinalTargetType' => 0, 'EvTargetSize' => 0, 'EvDistance' => ''];
    $progr = (int)(eq_one('SELECT MAX(EvProgr) AS m FROM Events WHERE EvTournament=' . $tid . ' AND EvTeamEvent=1')['m'] ?? 0) + 1;
    safe_w_sql('INSERT INTO Events SET EvTournament=' . $tid . ', EvTeamEvent=1, EvCode=' . StrSafe_DB($code) . ', EvEventName=' . StrSafe_DB($name)
        . ', EvProgr=' . $progr . ', EvShootOff=0, EvFinalFirstPhase=0, EvNumQualified=0, EvMatchMode=0'
        . ', EvGoldsChars=' . StrSafe_DB($tour['ToGoldsChars'] ?? '') . ', EvGolds=' . StrSafe_DB($tour['ToGolds'] ?? '')
        . ', EvXNineChars=' . StrSafe_DB($tour['ToXNineChars'] ?? '') . ', EvXNine=' . StrSafe_DB($tour['ToXNine'] ?? '')
        . ', EvFinalTargetType=' . (int)$model['EvFinalTargetType'] . ', EvTargetSize=' . (int)$model['EvTargetSize'] . ', EvDistance=' . StrSafe_DB((string)$model['EvDistance'])
        . ', EvElimEnds=4, EvElimArrows=6, EvElimSO=3, EvFinEnds=4, EvFinArrows=6, EvFinSO=3'
        . ', EvMixedTeam=' . ($mixed ? 1 : 0) . ', EvTeamCreationMode=' . $field . ', EvPartialTeam=0, EvMultiTeam=0');
    $values = [];
    foreach ($groups as $g => $def) {
        foreach ($def['profiles'] as $p) {
            [$d, $c] = explode('|', $p);
            $values[] = '(' . StrSafe_DB($code) . ', ' . (int)$g . ', ' . $tid . ', ' . StrSafe_DB($c) . ', ' . StrSafe_DB($d) . ", '', " . (int)$def['n'] . ', 0)';
        }
    }
    safe_w_sql('INSERT IGNORE INTO EventClass (EcCode, EcTeamEvent, EcTournament, EcClass, EcDivision, EcSubClass, EcNumber, EcExtraAddons) VALUES ' . implode(', ', $values));
    eq_recalc($code);
    return $code;
}

function eq_delete_event(int $tid, string $ev): void
{
    require_once 'Common/Lib/Fun_Phases.inc.php';
    deleteEvent($ev, 1, $tid);
    eq_param_set('teams.' . $ev, $tid, null);
}

/** "Désactiver": the three team flags to No for every archer, and the team events removed if asked. */
function eq_disable(int $tid, bool $deleteEvents): array
{
    $flags = eq_state($tid)['flags'];
    safe_w_sql('UPDATE Entries SET EnTimestamp=EnTimestamp, EnTeamClEvent=0, EnTeamFEvent=0, EnTeamMixEvent=0 WHERE EnTournament=' . $tid);
    $deleted = [];
    if ($deleteEvents) {
        foreach (array_keys(eq_events($tid)) as $code) {
            eq_delete_event($tid, (string)$code);
            $deleted[] = (string)$code;
        }
    }
    eq_recalc();
    return ['flags' => $flags, 'deleted' => $deleted];
}

/** A new code/name in club 2 or 3 for an event, listed as one of its teams even while empty. */
function eq_create_team(int $tid, string $ev, string $code, string $name): array
{
    $events = eq_events($tid);
    if (!isset($events[$ev])) {
        throw new InvalidArgumentException('Épreuve inconnue.');
    }
    if (!in_array($events[$ev]['mode'], [2, 3], true)) {
        throw new InvalidArgumentException('Cette épreuve forme ses équipes par club (champ 1) : on n’y crée pas d’équipe.');
    }
    $code = mb_strtoupper(trim($code));
    $name = trim($name);
    if (!preg_match('/^[A-Z0-9-]{2,10}$/u', $code) || $name === '' || mb_strlen($name) > 64) {
        throw new InvalidArgumentException('Donnez un code (2 à 10 lettres, chiffres ou tirets) et un nom (64 caractères au plus).');
    }
    if (eq_one('SELECT CoId FROM Countries WHERE CoTournament=' . $tid . ' AND CoCode=' . StrSafe_DB($code))) {
        throw new InvalidArgumentException('Le code ' . $code . ' existe déjà dans la compétition (club ou équipe).');
    }
    safe_w_sql('INSERT INTO Countries SET CoTournament=' . $tid . ', CoCode=' . StrSafe_DB($code) . ', CoName=' . StrSafe_DB($name) . ', CoNameComplete=' . StrSafe_DB($name));
    $id = (int)safe_w_last_id();
    $list = eq_created($tid, $ev);
    $list[] = $id;
    eq_param_set('teams.' . $ev, $tid, array_values(array_unique($list)));
    return ['id' => $id, 'code' => $code, 'name' => $name];
}

/** Removes an empty team created by the module (the code stays if an archer still uses it). */
function eq_drop_team(int $tid, string $ev, int $co): void
{
    $events = eq_events($tid);
    if (!isset($events[$ev]) || !in_array($co, eq_created($tid, $ev), true)) {
        throw new InvalidArgumentException('Seules les équipes créées ici peuvent être retirées.');
    }
    $flag = $events[$ev]['mixed'] ? 'mx' : 'fe';
    foreach (eq_entries($tid) as $e) {
        if ($e[$flag] && eq_team_field($events[$ev]['mode'], $e) === $co) {
            throw new InvalidArgumentException('Cette équipe a encore des archers : retirez-les d’abord.');
        }
    }
    $list = array_values(array_filter(eq_created($tid, $ev), fn($x) => $x !== $co));
    eq_param_set('teams.' . $ev, $tid, $list ?: null);
    $used = eq_one('SELECT COUNT(*) AS n FROM Entries WHERE EnTournament=' . $tid . ' AND (EnCountry=' . $co . ' OR EnCountry2=' . $co . ' OR EnCountry3=' . $co . ')');
    $other = false;
    foreach (array_keys(eq_events($tid)) as $code) {
        if (in_array($co, eq_created($tid, (string)$code), true)) {
            $other = true;
        }
    }
    if (!(int)($used['n'] ?? 0) && !$other) {
        safe_w_sql('DELETE FROM Countries WHERE CoTournament=' . $tid . ' AND CoId=' . $co);
    }
}

function eq_entry(int $tid, int $id): array
{
    foreach (eq_entries($tid) as $e) {
        if ($e['id'] === $id) {
            return $e;
        }
    }
    throw new InvalidArgumentException('Archer introuvable dans cette compétition.');
}

/** Other events that use the same flag and where the archer is currently a member. */
function eq_events_sharing(int $tid, array $event, int $id): array
{
    $entries = eq_entries($tid);
    $seconds = eq_second_shoots($entries);
    $out = [];
    foreach (eq_events($tid) as $code => $ev) {
        if ($code === $event['code'] || $ev['mixed'] !== $event['mixed']) {
            continue;
        }
        foreach (eq_teams($ev, $entries, $seconds) as $t) {
            foreach ($t['members'] as $m) {
                if ($m['id'] === $id) {
                    $out[] = (string)$code;
                }
            }
        }
    }
    return array_values(array_unique($out));
}

/** Puts an archer in a team of an event: team field (club 2/3) and the event's flag to Yes. */
function eq_add(int $tid, string $ev, int $id, int $co): array
{
    $events = eq_events($tid);
    if (!isset($events[$ev])) {
        throw new InvalidArgumentException('Épreuve inconnue.');
    }
    $event = $events[$ev];
    $e = eq_entry($tid, $id);
    $entries = eq_entries($tid);
    $seconds = eq_second_shoots($entries);
    if (isset($seconds[$id])) {
        throw new InvalidArgumentException($e['name'] . ' : autre tir (départ ' . $e['session'] . '), seul son premier départ (' . $seconds[$id] . ') dans cette arme et cette classe peut entrer dans une équipe.');
    }
    if ($e['status'] > 1) {
        throw new InvalidArgumentException($e['name'] . ' n’est pas en état de tirer (statut Ianseo) : Ianseo ne le mettrait dans aucune équipe.');
    }
    if (!eq_group_of($event['groups'], $e)) {
        throw new InvalidArgumentException($e['name'] . ' (' . $e['div'] . ' ' . $e['cls'] . ') n’a pas un profil admis dans ' . $ev . '.');
    }
    $flag = $event['mixed'] ? 'EnTeamMixEvent' : 'EnTeamFEvent';
    $set = [$flag . '=1'];
    switch ($event['mode']) {
        case 1:
            if ($e['c1'] !== $co) {
                throw new InvalidArgumentException($e['name'] . ' est licencié(e) dans un autre club : en équipes de club, il ne peut entrer que dans l’équipe de son club.');
            }
            break;
        case 2:
        case 3:
            $set[] = 'EnCountry' . $event['mode'] . '=' . $co;
            break;
        default: // club 2 if set, else club
            $set[] = 'EnCountry2=' . ($co === $e['c1'] ? 0 : $co);
    }
    if (!eq_one('SELECT CoId FROM Countries WHERE CoTournament=' . $tid . ' AND CoId=' . $co)) {
        throw new InvalidArgumentException('Équipe introuvable.');
    }
    $was = in_array($event['mode'], [2, 3], true) ? $e['c' . $event['mode']] : 0;
    safe_w_sql('UPDATE Entries SET EnTimestamp=EnTimestamp, ' . implode(', ', $set) . ' WHERE EnTournament=' . $tid . ' AND EnId=' . $id);
    eq_recalc();
    $names = eq_countries($tid);
    $from = $was && $was !== $co ? ($names[$was]['name'] ?? '') : '';
    return ['name' => $e['name'], 'team' => $names[$co]['name'] ?? '', 'from' => $from];
}

/**
 * Takes an archer out of a team: the event's flag back to No and, for club 2/3, the team field
 * emptied when it points at this team (so that ticking the flag again does not bring the archer back).
 */
function eq_remove(int $tid, string $ev, int $id): array
{
    $events = eq_events($tid);
    if (!isset($events[$ev])) {
        throw new InvalidArgumentException('Épreuve inconnue.');
    }
    $event = $events[$ev];
    $e = eq_entry($tid, $id);
    $also = eq_events_sharing($tid, $event, $id);
    $set = [($event['mixed'] ? 'EnTeamMixEvent' : 'EnTeamFEvent') . '=0'];
    if (in_array($event['mode'], [2, 3], true)) {
        $set[] = 'EnCountry' . $event['mode'] . '=0';
    }
    safe_w_sql('UPDATE Entries SET EnTimestamp=EnTimestamp, ' . implode(', ', $set) . ' WHERE EnTournament=' . $tid . ' AND EnId=' . $id);
    eq_recalc();
    return ['name' => $e['name'], 'also' => $also];
}

/** Second shoots lose their three team flags (Tir par Équipe, Épreuve par Équipe, Épreuve Équipe Mixte). */
function eq_fix_seconds(int $tid): int
{
    $entries = eq_entries($tid);
    $ids = [];
    foreach (eq_second_shoots($entries) as $id => $first) {
        foreach ($entries as $e) {
            if ($e['id'] === $id && ($e['cl'] || $e['fe'] || $e['mx'])) {
                $ids[] = $id;
            }
        }
    }
    if ($ids) {
        safe_w_sql('UPDATE Entries SET EnTimestamp=EnTimestamp, EnTeamClEvent=0, EnTeamFEvent=0, EnTeamMixEvent=0 WHERE EnTournament=' . $tid . ' AND EnId IN (' . implode(',', $ids) . ')');
        eq_recalc();
    }
    return count($ids);
}
