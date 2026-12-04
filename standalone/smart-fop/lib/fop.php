<?php
/**
 * Smart FOP — the field of play ("Aménagement du terrain") as Ianseo prints it, made readable
 * and editable: one block per thing on the field at a given time, targets in columns.
 *
 * Sources, the same as Ianseo's own FOP (Scheduler::FOP() in Common/Lib/Fun_Scheduler.php):
 *   - a qualification / elimination session × distance (DistanceInformation): its targets are the
 *     DiTargets text when it is set, else computed from the archers placed (same query as Ianseo:
 *     consecutive targets with the same face and distance make one zone); its warm-up shows the
 *     same zones;
 *   - a free line of the programme (Scheduler) with targets (SchTargets): a training, a warm-up…;
 *   - finals: FinSchedule (targets of each match, phase from Grids) and FinWarmup (FwTargets).
 * Ianseo's targets text: zones separated by ",", each "first-last@distance@label@face" (only the
 * range is required; a single target may be "7"). Labels and faces cannot hold "," nor "@".
 *
 * Writing: DiTargets of a session (or '' to go back to Ianseo's computation), and the free lines
 * with targets (Scheduler rows, created / changed / deleted, keyed by SchUID). Finals stay in
 * Ianseo or in the module Planif finales.
 */

function fp_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function fp_csrf_token(): string
{
    if (empty($_SESSION['fp_csrf'])) {
        $_SESSION['fp_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['fp_csrf'];
}

function fp_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

/** Ianseo's translation of a key, or the fallback when Ianseo has none (it answers "[[key@…]]"). */
function fp_t(string $key, string $module, string $fallback): string
{
    if (!function_exists('get_text')) {
        return $fallback;
    }
    $t = trim(strip_tags((string)($module === '' ? get_text($key) : get_text($key, $module))));
    return ($t === '' || $t === $key || strpos($t, '[[') !== false) ? $fallback : $t;
}

/* ---------- pure helpers ---------- */

/** Ianseo's targets text → zones [{from, to, dist, label, face}]. */
function fp_parse(string $s): array
{
    $out = [];
    foreach (explode(',', $s) as $block) {
        $p = explode('@', trim($block));
        if (!preg_match('/^\s*#?(\d+)\s*(?:-\s*#?(\d+))?\s*$/', $p[0] ?? '', $m)) {
            continue;
        }
        $a = (int)$m[1];
        $b = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : $a;
        if ($a < 1) {
            continue;
        }
        $out[] = [
            'from' => min($a, $b), 'to' => max($a, $b),
            'dist' => trim($p[1] ?? ''), 'label' => trim($p[2] ?? ''), 'face' => trim($p[3] ?? ''),
        ];
    }
    return $out;
}

function fp_clean_part($v, int $max = 60): string
{
    $s = trim(preg_replace('/\s+/u', ' ', str_replace([',', '@'], ' ', strip_tags((string)$v))));
    return mb_substr($s, 0, $max);
}

/** Zones (checked) → Ianseo's targets text. Throws on a range backwards, too big or overlapping. */
function fp_serialize(array $zones): string
{
    $parts = [];
    $taken = [];
    foreach ($zones as $z) {
        $a = (int)($z['from'] ?? 0);
        $b = (int)($z['to'] ?? 0);
        if ($a < 1 || $b < $a || $b > 999) {
            throw new InvalidArgumentException('Cibles invalides : de ' . $a . ' à ' . $b . '.');
        }
        foreach ($taken as [$x, $y]) {
            if ($a <= $y && $b >= $x) {
                throw new InvalidArgumentException('Deux zones se chevauchent sur les cibles ' . max($a, $x) . ' à ' . min($b, $y) . '.');
            }
        }
        $taken[] = [$a, $b];
        $p = ($a === $b ? (string)$a : "$a-$b") . '@' . fp_clean_part($z['dist'] ?? '', 20) . '@' . fp_clean_part($z['label'] ?? '') . '@' . fp_clean_part($z['face'] ?? '');
        $parts[] = rtrim($p, '@');
    }
    usort($parts, fn($x, $y) => (int)$x <=> (int)$y);
    return implode(',', $parts);
}

/** Targets sorted [n => props]: consecutive targets with the same key make one zone. */
function fp_group(array $byTarget, callable $key): array
{
    ksort($byTarget);
    $zones = [];
    $cur = null;
    foreach ($byTarget as $t => $z) {
        $k = $key($z);
        if ($cur && $cur['_k'] === $k && $t === $cur['to'] + 1) {
            $cur['to'] = $t;
            $cur['_all'][] = $z;
            continue;
        }
        if ($cur) {
            $zones[] = $cur;
        }
        $cur = $z + ['from' => $t, 'to' => $t, '_k' => $k, '_all' => [$z]];
    }
    if ($cur) {
        $zones[] = $cur;
    }
    return $zones;
}

function fp_add_minutes(string $hm, int $min): string
{
    [$h, $m] = array_map('intval', explode(':', $hm));
    $t = (($h * 60 + $m + $min) % 1440 + 1440) % 1440;
    return sprintf('%02d:%02d', intdiv($t, 60), $t % 60);
}

/* ---------- Ianseo data ---------- */

/** Archers of a session × distance, by target: face, distance name, division, letter. */
function fp_session_archers(int $tid, string $type, int $ses, int $dist): array
{
    $d = max(1, min(8, $dist));
    return fp_rows("SELECT QuTarget AS t, QuLetter AS l, IFNULL(Td$d, '') AS dist, IFNULL(TfName, '') AS face,
            EnDivision AS divc, IFNULL(DivDescription, EnDivision) AS divn
        FROM Entries
        INNER JOIN Qualifications ON QuId=EnId AND QuSession=$ses AND QuTarget>0
        INNER JOIN Session ON SesTournament=EnTournament AND SesOrder=QuSession AND SesType='$type'
        LEFT JOIN TournamentDistances ON TdTournament=EnTournament AND CONCAT(TRIM(EnDivision), TRIM(EnClass)) LIKE TdClasses
        LEFT JOIN TargetFaces ON TfTournament=EnTournament AND TfId=EnTargetFace
        LEFT JOIN Divisions ON DivTournament=EnTournament AND DivId=EnDivision
        WHERE EnTournament=$tid
        ORDER BY QuTarget, QuLetter");
}

/** Ianseo's own computation when DiTargets is empty: same face and distance in a row → one zone. */
function fp_auto_zones(array $archers): array
{
    $by = [];
    foreach ($archers as $a) {
        $t = (int)$a['t'];
        if (!isset($by[$t])) {
            $by[$t] = ['dist' => (string)$a['dist'], 'faces' => [], 'divs' => []];
        }
        $by[$t]['faces'][(string)$a['face']] = true;
        $by[$t]['divs'][$a['divn']] = true;
    }
    foreach ($by as &$z) {
        // a target shared by several faces reads as one: "Trispot … + Blason …"
        $f = array_keys(array_filter($z['faces'], fn($k) => $k !== '', ARRAY_FILTER_USE_KEY));
        sort($f);
        $z['face'] = implode(' + ', $f);
    }
    unset($z);
    $zones = [];
    foreach (fp_group($by, fn($z) => $z['face'] . '|' . $z['dist']) as $g) {
        $divs = [];
        foreach ($g['_all'] as $z) {
            $divs += $z['divs'];
        }
        $zones[] = ['from' => $g['from'], 'to' => $g['to'], 'dist' => $g['dist'], 'label' => implode(' · ', array_keys($divs)), 'face' => $g['face']];
    }
    return $zones;
}

/** Every block of the field, all days: sessions, their warm-ups, trainings, finals. */
function fp_blocks(int $tid): array
{
    $blocks = [];
    $qTitle = ['Q' => fp_t('Q-Session', 'Tournament', 'Qualifications'), 'E' => fp_t('E-Session', 'Tournament', 'Éliminatoires')];

    // sessions × distance
    $rows = fp_rows("SELECT DiType, DiSession, DiDistance, DiDay, DiStart, DiDuration, DiWarmStart, DiWarmDuration, DiOptions, DiTargets,
            SesName, SesAth4Target, SesTar4Session, SesFirstTarget, ToNumDist
        FROM DistanceInformation
        INNER JOIN Session ON SesTournament=DiTournament AND SesOrder=DiSession AND SesType=DiType
        INNER JOIN Tournament ON ToId=DiTournament
        WHERE DiTournament=$tid AND DiType IN ('Q','E') AND DiDay>'0001-01-01' AND DiStart>'00:00:00'
        ORDER BY DiDay, DiStart, DiSession, DiDistance");
    foreach ($rows as $r) {
        $type = $r['DiType'];
        $ses = (int)$r['DiSession'];
        $dist = (int)$r['DiDistance'];
        $archers = fp_session_archers($tid, $type, $ses, $dist);
        $occ = [];
        foreach ($archers as $a) {
            $occ[(int)$a['t']][] = (string)$a['l'];
        }
        $manual = trim((string)$r['DiTargets']) !== '';
        $zones = $manual ? fp_parse((string)$r['DiTargets']) : fp_auto_zones($archers);
        $name = $r['SesName'] !== '' ? $r['SesName'] : 'Départ ' . $ses;
        $start = substr($r['DiStart'], 0, 5);
        $lines = [$name . ((int)$r['ToNumDist'] > 1 ? ' · distance ' . $dist : '')];
        if (trim((string)$r['DiOptions']) !== '') {
            $lines[] = trim(strip_tags((string)$r['DiOptions']));
        }
        $base = [
            'day' => $r['DiDay'],
            'title' => $qTitle[$type],
            'src' => ['type' => $type, 'session' => $ses, 'distance' => $dist],
            'zones' => $zones,
            'manual' => $manual,
            'ath' => (int)$r['SesAth4Target'],
            'occ' => $occ,
            'field' => [(int)$r['SesFirstTarget'] ?: 1, ((int)$r['SesFirstTarget'] ?: 1) + (int)$r['SesTar4Session'] - 1],
        ];
        if ($r['DiWarmStart'] > '00:00:00') {
            $ws = substr($r['DiWarmStart'], 0, 5);
            $blocks[] = $base + [
                'id' => "W:$type:$ses:$dist", 'kind' => 'warm', 'start' => $ws, 'dur' => (int)$r['DiWarmDuration'],
                'end' => (int)$r['DiWarmDuration'] ? fp_add_minutes($ws, (int)$r['DiWarmDuration']) : '',
                'lines' => [fp_t('WarmUp', 'Tournament', 'Échauffement') . ' · ' . $name], 'editable' => false,
            ];
        }
        $blocks[] = $base + [
            'id' => "S:$type:$ses:$dist", 'kind' => 'session', 'start' => $start, 'dur' => (int)$r['DiDuration'],
            'end' => (int)$r['DiDuration'] ? fp_add_minutes($start, (int)$r['DiDuration']) : '',
            'lines' => $lines, 'editable' => true,
        ];
    }

    // free lines of the programme with targets
    foreach (fp_rows("SELECT SchUID, SchDay, SchStart, SchDuration, SchTitle, SchSubTitle, SchText, SchTargets
            FROM Scheduler WHERE SchTournament=$tid AND SchTargets!='' AND SchDay>'0001-01-01' ORDER BY SchDay, SchStart, SchOrder") as $r) {
        $start = substr($r['SchStart'], 0, 5);
        $blocks[] = [
            'id' => 'Z:' . $r['SchUID'], 'kind' => 'train', 'day' => $r['SchDay'], 'start' => $start, 'dur' => (int)$r['SchDuration'],
            'end' => (int)$r['SchDuration'] ? fp_add_minutes($start, (int)$r['SchDuration']) : '',
            'title' => (string)$r['SchTitle'], 'lines' => array_values(array_filter([(string)$r['SchSubTitle'], (string)$r['SchText']], 'strlen')),
            'sub' => (string)$r['SchSubTitle'], 'text' => (string)$r['SchText'],
            'src' => ['uid' => (string)$r['SchUID']], 'zones' => fp_parse((string)$r['SchTargets']), 'manual' => true,
            'ath' => 0, 'occ' => [], 'editable' => true,
        ];
    }

    // finals: each match's target
    $fin = fp_rows("SELECT FSTeamEvent AS team, FSEvent AS ev, FSMatchNo AS m, CAST(FSTarget AS UNSIGNED) AS t, FSLetter AS letter,
            FSScheduledDate AS day, FSScheduledTime AS tm, FSScheduledLen AS len, GrPhase, EvFinalFirstPhase, EvDistance, EvTargetSize, IFNULL(TarDescr, '') AS tar
        FROM FinSchedule
        INNER JOIN Events ON EvTournament=FSTournament AND EvCode=FSEvent AND EvTeamEvent=FSTeamEvent
        INNER JOIN Grids ON GrMatchNo=FSMatchNo
        LEFT JOIN Targets ON TarId=EvFinalTargetType
        WHERE FSTournament=$tid AND CAST(FSTarget AS UNSIGNED)>0 AND FSScheduledDate>'0001-01-01' AND FSScheduledTime>'00:00:00'
        ORDER BY FSScheduledDate, FSScheduledTime, FSTeamEvent, CAST(FSTarget AS UNSIGNED)");
    $slots = [];
    foreach ($fin as $f) {
        $k = $f['day'] . '|' . substr($f['tm'], 0, 5) . '|' . $f['team'];
        $t = (int)$f['t'];
        $slots[$k]['rows'][$t] = [
            'ev' => $f['ev'],
            'phase' => fp_phase_name((int)$f['EvFinalFirstPhase'], (int)$f['GrPhase']),
            'dist' => $f['EvDistance'] !== '' && $f['EvDistance'] !== null ? $f['EvDistance'] . ' m' : '',
            'face' => trim(($f['tar'] !== '' ? fp_t($f['tar'], '', '') : '') . ((int)$f['EvTargetSize'] ? ' ' . (int)$f['EvTargetSize'] . ' cm' : '')),
        ];
        $slots[$k]['n'][$t] = ($slots[$k]['n'][$t] ?? 0) + 1;
        $slots[$k]['len'] = max((int)($slots[$k]['len'] ?? 0), (int)$f['len']);
        $slots[$k]['events'][$f['ev']] = true;
    }
    foreach ($slots as $k => $s) {
        [$day, $start, $team] = explode('|', $k);
        $zones = [];
        foreach (fp_group($s['rows'], fn($z) => $z['ev'] . '|' . $z['phase']) as $g) {
            $zones[] = ['from' => $g['from'], 'to' => $g['to'], 'dist' => $g['dist'], 'label' => $g['ev'], 'phase' => $g['phase'], 'face' => $g['face']];
        }
        $blocks[] = [
            'id' => 'F:' . md5($k), 'kind' => 'finals', 'day' => $day, 'start' => $start, 'dur' => (int)$s['len'],
            'end' => $s['len'] ? fp_add_minutes($start, (int)$s['len']) : '',
            'title' => $team ? fp_t('T-Session', 'Tournament', 'Finales par équipes') : fp_t('I-Session', 'Tournament', 'Finales individuelles'),
            'lines' => [implode(', ', array_keys($s['events']))],
            'src' => [], 'zones' => $zones, 'manual' => true, 'ath' => 0, 'occ' => [], 'editable' => false,
        ];
    }

    // finals warm-ups
    foreach (fp_rows("SELECT FwEvent, FwTeamEvent, FwDay, FwTime, FwDuration, FwTargets, FwOptions
            FROM FinWarmup WHERE FwTournament=$tid AND FwTargets!='' AND FwDay>'0001-01-01' ORDER BY FwDay, FwTime") as $r) {
        $start = substr($r['FwTime'], 0, 5);
        $zones = [];
        foreach (fp_parse((string)$r['FwTargets']) as $z) {
            $zones[] = ['label' => $r['FwEvent']] + $z;
        }
        $blocks[] = [
            'id' => 'FW:' . md5(implode('|', $r)), 'kind' => 'finwarm', 'day' => $r['FwDay'], 'start' => $start, 'dur' => (int)$r['FwDuration'],
            'end' => (int)$r['FwDuration'] ? fp_add_minutes($start, (int)$r['FwDuration']) : '',
            'title' => fp_t('WarmUp', 'Tournament', 'Échauffement'), 'lines' => array_values(array_filter([$r['FwEvent'], (string)$r['FwOptions']], 'strlen')),
            'src' => [], 'zones' => $zones, 'manual' => true, 'ath' => 0, 'occ' => [], 'editable' => false,
        ];
    }

    usort($blocks, fn($a, $b) => [$a['day'], $a['start'], $a['kind'] === 'warm' ? 0 : 1] <=> [$b['day'], $b['start'], $b['kind'] === 'warm' ? 0 : 1]);
    return $blocks;
}

function fp_phase_name(int $first, int $grPhase): string
{
    if ($grPhase === 0) return fp_t('0_Phase', 'Tournament', 'Finale');
    if ($grPhase === 1) return fp_t('1_Phase', 'Tournament', 'Petite finale');
    $p = function_exists('namePhase') ? (int)namePhase($first, $grPhase) : $grPhase;
    return '1/' . $p;
}

/** The targets of the field: the sessions' targets, widened to every zone placed. */
function fp_field(int $tid, array $blocks): array
{
    $min = 1;
    $max = 0;
    foreach (fp_rows("SELECT SesFirstTarget, SesTar4Session FROM Session WHERE SesTournament=$tid AND SesTar4Session>0") as $s) {
        $max = max($max, max(1, (int)$s['SesFirstTarget']) + (int)$s['SesTar4Session'] - 1);
    }
    foreach ($blocks as $b) {
        foreach ($b['zones'] as $z) {
            $max = max($max, (int)$z['to']);
        }
    }
    return [$min, max($max, 10)];
}

/** Suggestions for the editor: the faces and the divisions of the competition, its distances. */
function fp_choices(int $tid): array
{
    $faces = array_column(fp_rows("SELECT DISTINCT TfName FROM TargetFaces WHERE TfTournament=$tid AND TfName!='' ORDER BY TfName"), 'TfName');
    $labels = array_column(fp_rows("SELECT DivDescription FROM Divisions WHERE DivTournament=$tid AND DivAthlete=1 ORDER BY DivViewOrder"), 'DivDescription');
    $dists = [];
    foreach (fp_rows("SELECT Td1, Td2, Td3, Td4, Td5, Td6, Td7, Td8 FROM TournamentDistances WHERE TdTournament=$tid") as $r) {
        foreach ($r as $v) {
            if ($v !== '' && $v !== '-' && $v !== null) {
                $dists[$v] = true;
            }
        }
    }
    return ['faces' => $faces, 'labels' => array_values(array_filter($labels, 'strlen')), 'dists' => array_keys($dists)];
}

function fp_tournament(int $tid): array
{
    $t = fp_rows("SELECT ToCode, ToName, ToWhere, ToWhenFrom, ToWhenTo FROM Tournament WHERE ToId=$tid")[0] ?? [];
    return ['code' => (string)($t['ToCode'] ?? ''), 'name' => (string)($t['ToName'] ?? ''), 'where' => (string)($t['ToWhere'] ?? ''),
        'from' => (string)($t['ToWhenFrom'] ?? ''), 'to' => (string)($t['ToWhenTo'] ?? '')];
}

function fp_days(int $tid, array $blocks): array
{
    $t = fp_tournament($tid);
    $days = [];
    if ($t['from'] > '0001-01-01') {
        $d = new DateTime($t['from']);
        $to = new DateTime(max($t['from'], $t['to'] ?: $t['from']));
        for ($i = 0; $d <= $to && $i < 31; $i++, $d->modify('+1 day')) {
            $days[] = $d->format('Y-m-d');
        }
    }
    foreach ($blocks as $b) {
        $days[] = $b['day'];
    }
    $days = array_values(array_unique($days));
    sort($days);
    return $days;
}

/* ---------- writing ---------- */

/** Targets of a session × distance: the zones, or null to go back to Ianseo's computation. */
function fp_session_save(int $tid, array $in): void
{
    $type = (string)($in['type'] ?? '');
    if (!in_array($type, ['Q', 'E'], true)) {
        throw new InvalidArgumentException('Départ inconnu.');
    }
    $where = "DiTournament=$tid AND DiType='$type' AND DiSession=" . (int)($in['session'] ?? 0) . ' AND DiDistance=' . (int)($in['distance'] ?? 0);
    if (!fp_rows("SELECT 1 FROM DistanceInformation WHERE $where")) {
        throw new InvalidArgumentException('Ce départ n’existe plus : rechargez la page.');
    }
    $text = isset($in['zones']) && is_array($in['zones']) ? fp_serialize($in['zones']) : '';
    safe_w_sql('UPDATE DistanceInformation SET DiTargets=' . StrSafe_DB($text) . " WHERE $where");
}

/** A training (free line of the programme with targets): new or changed. Returns its SchUID. */
function fp_train_save(int $tid, array $in): string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['day'] ?? '')) || !checkdate((int)substr($in['day'], 5, 2), (int)substr($in['day'], 8, 2), (int)substr($in['day'], 0, 4))) {
        throw new InvalidArgumentException('Jour invalide.');
    }
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)($in['start'] ?? ''))) {
        throw new InvalidArgumentException('Heure invalide.');
    }
    $day = $in['day'];
    $start = $in['start'];
    $dur = (int)($in['dur'] ?? 0);
    if ($dur < 0 || $dur > 1440) {
        throw new InvalidArgumentException('Durée invalide.');
    }
    $clean = fn($v) => mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$v))), 0, 255);
    $title = $clean($in['title'] ?? '');
    if ($title === '') {
        throw new InvalidArgumentException('Donnez un titre (ex. : Entraînement).');
    }
    $zones = is_array($in['zones'] ?? null) ? $in['zones'] : [];
    if (!$zones) {
        throw new InvalidArgumentException('Placez au moins une zone de cibles.');
    }
    $targets = fp_serialize($zones);
    $uid = preg_replace('/[^a-f0-9]/', '', (string)($in['uid'] ?? ''));
    $cur = $uid ? (fp_rows("SELECT SchDay, SchStart FROM Scheduler WHERE SchTournament=$tid AND SchUID=" . StrSafe_DB($uid))[0] ?? null) : null;
    if ($uid && !$cur) {
        throw new InvalidArgumentException('Cette phase n’existe plus : rechargez la page.');
    }
    $set = 'SchDay=' . StrSafe_DB($day) . ', SchStart=' . StrSafe_DB($start . ':00') . ", SchDuration=$dur, SchTitle=" . StrSafe_DB($title)
        . ', SchSubTitle=' . StrSafe_DB($clean($in['sub'] ?? '')) . ', SchText=' . StrSafe_DB($clean($in['text'] ?? ''))
        . ', SchTargets=' . StrSafe_DB($targets) . ', SchTimestamp=NOW()';
    if (!$cur || $cur['SchDay'] !== $day || substr($cur['SchStart'], 0, 5) !== $start) {
        $max = fp_rows("SELECT MAX(SchOrder) m FROM Scheduler WHERE SchTournament=$tid AND SchDay=" . StrSafe_DB($day) . ' AND SchStart=' . StrSafe_DB($start . ':00'))[0]['m'] ?? null;
        $set .= ', SchOrder=' . ($max === null ? 1 : min(255, (int)$max + 1));
    }
    if ($cur) {
        safe_w_sql("UPDATE Scheduler SET $set WHERE SchTournament=$tid AND SchUID=" . StrSafe_DB($uid));
        return $uid;
    }
    $uid = md5(uniqid((string)mt_rand(), true));
    safe_w_sql("INSERT INTO Scheduler SET SchTournament=$tid, SchUID='$uid', SchLink='', SchLocation='', SchShift=NULL, $set");
    return $uid;
}

function fp_train_delete(int $tid, string $uid): void
{
    $uid = preg_replace('/[^a-f0-9]/', '', $uid);
    if ($uid === '') {
        throw new InvalidArgumentException('Phase inconnue.');
    }
    safe_w_sql("DELETE FROM Scheduler WHERE SchTournament=$tid AND SchUID=" . StrSafe_DB($uid));
}
