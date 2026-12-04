<?php
/**
 * Planif finales — a field view of the finals: time slots × the targets of the field, where the
 * phases of the events (and of their sub-events) are dropped as blocks. Each block writes the time
 * and the targets of its matches into Ianseo, as Ianseo's own "Programmation" pages do.
 *
 * Ianseo's model (Final/Individual/WriteTarget.php, WriteDateTime.php):
 *   - a match is a pair of MatchNo (2k, 2k+1); phase p (grid phase) holds MatchNo 2p … 4p-1,
 *     the final 0-1 and the bronze final 2-3;
 *   - FinSchedule, one row per MatchNo: FSTarget (padded to 4), FSLetter ("0007", or "0007A" /
 *     "0007B" when both archers share the target), FSScheduledDate / Time / Len;
 *   - Events.EvFinalAthTarget: one bit per phase (GrBitPhase: 1 for the final, 2 the bronze,
 *     2p otherwise) set when the two archers of a match share a target;
 *   - first phase of a bracket: matches with a bye (seed beyond the participants, or 0 in
 *     GrPosition2 for the 1/12, 1/24, 1/48 brackets) get no target.
 *
 * The plan (slots and blocks) is kept in ModulesParameters 'PlanifFinales' / 'plan' for the
 * competition.
 */

const PF_MODULE = 'PlanifFinales';
const PF_PAD = 4; // Ianseo's TargetNoPadding

function pf_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function pf_csrf_token(): string
{
    if (empty($_SESSION['pf_csrf'])) {
        $_SESSION['pf_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['pf_csrf'];
}

function pf_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

/* ---------- phases (pure, mirrors Common/Lib/Fun_Phases.inc.php) ---------- */

function pf_value_first(int $start): int
{
    return [48 => 64, 24 => 32, 14 => 16, 12 => 16, 7 => 8][$start] ?? $start;
}

function pf_name_phase(int $start, int $cur): int
{
    if ($start === 48 && $cur === 64) return 48;
    if (($start === 48 || $start === 24) && $cur === 32) return 24;
    if ($start === 14 && $cur === 16) return 14;
    if ($start === 12 && $cur === 16) return 12;
    if ($start === 7 && $cur === 8) return 7;
    return $cur;
}

function pf_use_pos2(int $start, int $cur): bool
{
    return ($start === 24 && $cur === 32) || ($start === 48 && ($cur === 64 || $cur === 32)) || ($start === 12 && $cur === 16);
}

function pf_is_first(int $start, int $cur): bool
{
    return $start === $cur || pf_value_first($start) === $cur;
}

/** Grid phases of a bracket, first to last: 8 → [8, 4, 2, 1, 0], 12 → [16, 8, 4, 2, 1, 0]. */
function pf_grid_phases(int $start): array
{
    if ($start <= 0) {
        return [];
    }
    $out = [];
    for ($g = pf_value_first($start); $g >= 2; $g = intdiv($g, 2)) {
        $out[] = $g;
    }
    $out[] = 1;
    $out[] = 0;
    return $out;
}

function pf_phase_label(int $start, int $grid): string
{
    if ($grid === 0) return 'Finale';
    if ($grid === 1) return 'Petite finale';
    return '1/' . pf_name_phase($start, $grid);
}

/** GrBitPhase of a grid phase: the bit of EvFinalAthTarget. */
function pf_phase_bit(int $grid): int
{
    return $grid === 0 ? 1 : $grid * 2;
}

/** The matches of a grid phase, as pairs of MatchNo. */
function pf_pairs(int $grid): array
{
    if ($grid === 0) return [[0, 1]];
    if ($grid === 1) return [[2, 3]];
    $out = [];
    for ($m = 2 * $grid; $m < 4 * $grid; $m += 2) {
        $out[] = [$m, $m + 1];
    }
    return $out;
}

/**
 * The matches really shot in a phase: in the first phase(s) of a bracket a seed beyond the
 * participants (or a 0 in GrPosition2) is a bye, and that match gets no target.
 * $grid: MatchNo => [GrPosition, GrPosition2]; $n: participants.
 */
function pf_played(int $start, int $phase, array $grid, int $n): array
{
    $pairs = pf_pairs($phase);
    $pos2 = pf_use_pos2($start, $phase);
    if (!$pos2 && !pf_is_first($start, $phase)) {
        return $pairs;
    }
    $out = [];
    foreach ($pairs as $p) {
        $ok = true;
        foreach ($p as $m) {
            $pos = (int)($grid[$m][$pos2 ? 1 : 0] ?? 0);
            if ($pos <= 0 || ($n > 0 && $pos > $n)) {
                $ok = false;
            }
        }
        if ($ok) {
            $out[] = $p;
        }
    }
    return $out;
}

/**
 * Targets of a block: matches side by side from $start, one archer per target (2 targets per
 * match) or both on one target (A / B), with an empty target between matches when $gap.
 * Returns ['slots' => [MatchNo => [target, letter]], 'width' => targets used].
 */
function pf_layout(array $pairs, int $start, int $ath, int $gap): array
{
    $t = $start;
    $slots = [];
    foreach ($pairs as $p) {
        $tg = str_pad((string)$t, PF_PAD, '0', STR_PAD_LEFT);
        if ($ath === 2) {
            $slots[$p[0]] = [$t, $tg . 'A'];
            $slots[$p[1]] = [$t, $tg . 'B'];
            $t += 1;
        } else {
            $slots[$p[0]] = [$t, $tg];
            $slots[$p[1]] = [$t + 1, str_pad((string)($t + 1), PF_PAD, '0', STR_PAD_LEFT)];
            $t += 2;
        }
        $t += $gap ? 1 : 0;
    }
    $width = $pairs ? $t - $start - ($gap ? 1 : 0) : 0;
    return ['slots' => $slots, 'width' => $width];
}

/* ---------- Ianseo data ---------- */

/** Events with a bracket (round robin excluded), their phases and the matches really shot. */
function pf_events(int $tid): array
{
    if ($tid <= 0) {
        return [];
    }
    $grid = [];
    foreach (pf_rows('SELECT GrMatchNo, GrPosition, GrPosition2 FROM Grids') as $r) {
        $grid[(int)$r['GrMatchNo']] = [(int)$r['GrPosition'], (int)$r['GrPosition2']];
    }
    $count = [];
    foreach (pf_rows("SELECT IndEvent, COUNT(*) n FROM Individuals INNER JOIN Entries ON EnId=IndId AND EnTournament=IndTournament
            WHERE IndTournament=$tid AND EnIndFEvent=1 AND EnStatus<=1 GROUP BY IndEvent") as $r) {
        $count[(string)$r['IndEvent']] = (int)$r['n'];
    }
    $out = [];
    foreach (pf_rows("SELECT EvCode, EvTeamEvent, EvEventName, EvFinalFirstPhase, EvNumQualified, EvCodeParent,
            EvCodeParentWinnerBranch, EvWinnerFinalRank, EvFinalAthTarget, EvElimType, EvProgr
        FROM Events WHERE EvTournament=$tid AND EvFinalFirstPhase>0 AND EvElimType<>5
        ORDER BY EvTeamEvent, EvProgr, EvCode") as $e) {
        $code = (string)$e['EvCode'];
        $team = (int)$e['EvTeamEvent'];
        $start = (int)$e['EvFinalFirstPhase'];
        $nq = (int)$e['EvNumQualified'];
        $real = $team === 0 && (string)$e['EvCodeParent'] === '' ? ($count[$code] ?? 0) : 0;
        $n = $real > 0 && ($nq <= 0 || $real < $nq) ? $real : $nq;
        $phases = [];
        foreach (pf_grid_phases($start) as $g) {
            $played = pf_played($start, $g, $grid, $n);
            $phases[] = [
                'phase' => $g,
                'label' => pf_phase_label($start, $g),
                'pairs' => $played,
                'ath' => ((int)$e['EvFinalAthTarget'] & pf_phase_bit($g)) ? 2 : 1,
            ];
        }
        $out[] = [
            'key' => $team . '|' . $code,
            'code' => $code,
            'team' => $team,
            'name' => (string)$e['EvEventName'],
            'parent' => (string)$e['EvCodeParent'] !== '' ? $team . '|' . $e['EvCodeParent'] : '',
            'winnerBranch' => (int)$e['EvCodeParentWinnerBranch'] === 1,
            'rank' => max(1, (int)$e['EvWinnerFinalRank']),
            'size' => $n,
            'start' => $start,
            'phases' => $phases,
        ];
    }
    return $out;
}

/* ---------- the plan ---------- */

function pf_plan_default(int $tid): array
{
    $max = 0;
    if ($tid > 0) {
        $max = (int)(pf_rows("SELECT MAX(QuTarget) m FROM Qualifications INNER JOIN Entries ON EnId=QuId WHERE EnTournament=$tid")[0]['m'] ?? 0);
    }
    return ['field' => ['from' => 1, 'to' => max(8, $max ?: 20)], 'slots' => [], 'blocks' => []];
}

function pf_plan_load(int $tid): ?array
{
    $r = pf_rows('SELECT MpValue FROM ModulesParameters WHERE MpModule=' . StrSafe_DB(PF_MODULE) . " AND MpParameter='plan' AND MpTournament=$tid");
    $p = $r ? json_decode((string)$r[0]['MpValue'], true) : null;
    return is_array($p) ? $p : null;
}

function pf_plan_save(int $tid, array $plan): void
{
    safe_w_sql('INSERT INTO ModulesParameters (MpModule, MpParameter, MpTournament, MpValue) VALUES ('
        . StrSafe_DB(PF_MODULE) . ", 'plan', $tid, " . StrSafe_DB(json_encode($plan, JSON_UNESCAPED_UNICODE)) . ')
        ON DUPLICATE KEY UPDATE MpValue=VALUES(MpValue)');
}

/** Checks and normalises a plan sent by the page against the events. */
function pf_plan_clean(array $p, array $events, array $days): array
{
    $from = (int)($p['field']['from'] ?? 1);
    $to = (int)($p['field']['to'] ?? 0);
    if ($from < 1 || $to < $from || $to > 999) {
        throw new InvalidArgumentException('Cibles du terrain : de 1 à 999, la première avant la dernière.');
    }
    $slots = [];
    foreach ((array)($p['slots'] ?? []) as $s) {
        $id = preg_replace('/[^a-z0-9]/i', '', (string)($s['id'] ?? ''));
        $date = (string)($s['date'] ?? '');
        $time = (string)($s['time'] ?? '');
        $len = (int)($s['len'] ?? 0);
        if ($id === '' || isset($slots[$id])) {
            throw new InvalidArgumentException('Créneau sans identifiant.');
        }
        // any real day: finals may be shot after the dates the competition was created with
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $dm) || !checkdate((int)$dm[2], (int)$dm[3], (int)$dm[1])) {
            throw new InvalidArgumentException('Date invalide : ' . $date . '.');
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            throw new InvalidArgumentException('Heure invalide : ' . $time . '.');
        }
        if ($len < 0 || $len > 600) {
            throw new InvalidArgumentException('Durée invalide.');
        }
        $slots[$id] = ['id' => $id, 'date' => $date, 'time' => $time, 'len' => $len];
    }
    $byKey = array_column($events, null, 'key');
    $blocks = [];
    $seen = [];
    foreach ((array)($p['blocks'] ?? []) as $b) {
        $ev = (string)($b['ev'] ?? '');
        $ph = (int)($b['phase'] ?? -1);
        $slot = (string)($b['slot'] ?? '');
        if (!isset($byKey[$ev]) || !in_array($ph, array_column($byKey[$ev]['phases'], 'phase'), true)) {
            continue; // event or phase gone from Ianseo
        }
        if (!isset($slots[$slot])) {
            throw new InvalidArgumentException('Bloc sans créneau.');
        }
        if (isset($seen[$ev . '#' . $ph])) {
            throw new InvalidArgumentException('Une phase ne se place qu’une fois.');
        }
        $seen[$ev . '#' . $ph] = true;
        $start = (int)($b['start'] ?? 0);
        if ($start < $from || $start > $to) {
            throw new InvalidArgumentException('Bloc hors du terrain.');
        }
        $blocks[] = [
            'ev' => $ev, 'phase' => $ph, 'slot' => $slot, 'start' => $start,
            'ath' => (int)($b['ath'] ?? 1) === 2 ? 2 : 1,
            'gap' => !empty($b['gap']) ? 1 : 0,
        ];
    }
    return ['field' => ['from' => $from, 'to' => $to], 'slots' => array_values($slots), 'blocks' => $blocks];
}

/**
 * Writes the plan into Ianseo: for every placed phase, time and length on all its matches,
 * targets on the matches really shot (none on a bye), the "both on one target" bit of the
 * phase. Phases taken off the plan since $before get their time and targets cleared.
 */
function pf_apply(int $tid, array $plan, array $before, array $events): int
{
    $byKey = array_column($events, null, 'key');
    $slots = array_column($plan['slots'], null, 'id');
    $placed = [];
    $n = 0;
    foreach ($plan['blocks'] as $b) {
        $e = $byKey[$b['ev']];
        $ph = null;
        foreach ($e['phases'] as $x) {
            if ($x['phase'] === $b['phase']) {
                $ph = $x;
            }
        }
        $s = $slots[$b['slot']];
        $lay = pf_layout($ph['pairs'], $b['start'], $b['ath'], $b['gap']);
        $ev = StrSafe_DB($e['code']);
        $team = (int)$e['team'];
        foreach (pf_pairs($b['phase']) as $pair) {
            foreach ($pair as $m) {
                $tg = isset($lay['slots'][$m]) ? str_pad((string)$lay['slots'][$m][0], PF_PAD, '0', STR_PAD_LEFT) : '';
                $lt = isset($lay['slots'][$m]) ? $lay['slots'][$m][1] : '';
                $set = 'FSTarget=' . StrSafe_DB($tg) . ', FSLetter=' . StrSafe_DB($lt)
                    . ', FSScheduledDate=' . StrSafe_DB($s['date']) . ', FSScheduledTime=' . StrSafe_DB($s['time'] . ':00')
                    . ', FSScheduledLen=' . (int)$s['len'];
                safe_w_sql("INSERT INTO FinSchedule SET FSEvent=$ev, FSTeamEvent=$team, FSMatchNo=$m, FSTournament=$tid,
                    FsOdfMatchName=0, FsLJudge=0, FsTJudge=0, $set
                    ON DUPLICATE KEY UPDATE $set");
                $n++;
            }
        }
        $bit = pf_phase_bit($b['phase']);
        safe_w_sql('UPDATE Events SET EvFinalAthTarget=' . ($b['ath'] === 2 ? "EvFinalAthTarget | $bit" : "EvFinalAthTarget & ~$bit")
            . " WHERE EvTournament=$tid AND EvTeamEvent=$team AND EvCode=$ev");
        $placed[$b['ev'] . '#' . $b['phase']] = true;
    }
    foreach ((array)($before['blocks'] ?? []) as $b) {
        $k = ($b['ev'] ?? '') . '#' . ($b['phase'] ?? '');
        if (isset($placed[$k]) || !isset($byKey[$b['ev'] ?? ''])) {
            continue;
        }
        $e = $byKey[$b['ev']];
        $ms = array_merge(...pf_pairs((int)$b['phase']));
        safe_w_sql("UPDATE FinSchedule SET FSTarget='', FSLetter='', FSScheduledDate=0, FSScheduledTime=NULL, FSScheduledLen=0
            WHERE FSTournament=$tid AND FSTeamEvent=" . (int)$e['team'] . ' AND FSEvent=' . StrSafe_DB($e['code'])
            . ' AND FSMatchNo IN (' . implode(',', $ms) . ')');
    }
    return $n;
}

/**
 * First opening: a plan rebuilt from what Ianseo already has (phases with a time), so the
 * page starts from the current schedule instead of an empty field.
 */
function pf_import(int $tid, array $events): array
{
    $plan = pf_plan_default($tid);
    $byCode = [];
    foreach ($events as $e) {
        $byCode[$e['team'] . '|' . $e['code']] = $e;
    }
    $phaseOf = [];
    foreach ($events as $e) {
        foreach ($e['phases'] as $ph) {
            foreach (pf_pairs($ph['phase']) as $p) {
                $phaseOf[$e['key']][$p[0]] = $ph['phase'];
                $phaseOf[$e['key']][$p[1]] = $ph['phase'];
            }
        }
    }
    $groups = [];
    foreach (pf_rows("SELECT FSEvent, FSTeamEvent, FSMatchNo, FSTarget, FSScheduledDate, FSScheduledTime, FSScheduledLen FROM FinSchedule
            WHERE FSTournament=$tid AND FSScheduledDate>'0000-00-00' AND FSScheduledTime IS NOT NULL") as $r) {
        $k = $r['FSTeamEvent'] . '|' . $r['FSEvent'];
        if (!isset($byCode[$k], $phaseOf[$k][(int)$r['FSMatchNo']])) {
            continue;
        }
        $ph = $phaseOf[$k][(int)$r['FSMatchNo']];
        $g = &$groups[$k . '#' . $ph];
        $g['ev'] = $k;
        $g['phase'] = $ph;
        $g['date'] = (string)$r['FSScheduledDate'];
        $g['time'] = substr((string)$r['FSScheduledTime'], 0, 5);
        $g['len'] = max((int)($g['len'] ?? 0), (int)$r['FSScheduledLen']);
        if ((int)$r['FSTarget'] > 0) {
            $g['targets'][] = (int)$r['FSTarget'];
        }
        unset($g);
    }
    $slotIds = [];
    $max = $plan['field']['to'];
    foreach ($groups as $g) {
        if (empty($g['targets'])) {
            continue;
        }
        $sk = $g['date'] . ' ' . $g['time'];
        if (!isset($slotIds[$sk])) {
            $slotIds[$sk] = 's' . (count($slotIds) + 1);
            $plan['slots'][] = ['id' => $slotIds[$sk], 'date' => $g['date'], 'time' => $g['time'], 'len' => $g['len'] ?: 30];
        }
        $ath = 1;
        foreach ($byCode[$g['ev']]['phases'] as $ph) {
            if ($ph['phase'] === $g['phase']) {
                $ath = $ph['ath'];
            }
        }
        $t = array_values(array_unique($g['targets']));
        sort($t);
        $step = count($t) > 1 ? $t[1] - $t[0] : 0;
        $gap = $ath === 2 ? (int)($step > 1) : (int)(count($t) > 2 && $t[2] - $t[1] > 1);
        $max = max($max, end($t));
        $plan['blocks'][] = ['ev' => $g['ev'], 'phase' => $g['phase'], 'slot' => $slotIds[$sk], 'start' => $t[0], 'ath' => $ath, 'gap' => $gap];
    }
    $plan['field']['to'] = $max;
    usort($plan['slots'], fn($a, $b) => strcmp($a['date'] . $a['time'], $b['date'] . $b['time']));
    return $plan;
}

/**
 * Blocks whose matches no longer have, in Ianseo, the time and targets the plan gives them
 * (changed in Ianseo's own pages, or its schedule deleted when the first phase changed).
 */
function pf_drift(int $tid, array $plan, array $events): array
{
    if (!$plan['blocks']) {
        return [];
    }
    $byKey = array_column($events, null, 'key');
    $slots = array_column($plan['slots'], null, 'id');
    $have = [];
    foreach (pf_rows("SELECT FSEvent, FSTeamEvent, FSMatchNo, FSLetter, FSScheduledDate, FSScheduledTime FROM FinSchedule WHERE FSTournament=$tid") as $r) {
        $have[$r['FSTeamEvent'] . '|' . $r['FSEvent']][(int)$r['FSMatchNo']] = $r['FSLetter'] . '@' . $r['FSScheduledDate'] . ' ' . substr((string)$r['FSScheduledTime'], 0, 5);
    }
    $out = [];
    foreach ($plan['blocks'] as $b) {
        $e = $byKey[$b['ev']] ?? null;
        $s = $slots[$b['slot']] ?? null;
        if (!$e || !$s) {
            continue;
        }
        $ph = null;
        foreach ($e['phases'] as $x) {
            if ($x['phase'] === (int)$b['phase']) {
                $ph = $x;
            }
        }
        if (!$ph) {
            continue;
        }
        $lay = pf_layout($ph['pairs'], (int)$b['start'], (int)$b['ath'], (int)$b['gap']);
        foreach ($lay['slots'] as $m => $t) {
            if (($have[$b['ev']][$m] ?? '') !== $t[1] . '@' . $s['date'] . ' ' . $s['time']) {
                $out[] = $b['ev'] . '#' . $b['phase'];
                break;
            }
        }
    }
    return $out;
}

/** Days of the competition, YYYY-MM-DD. */
function pf_days(int $tid): array
{
    $t = pf_rows("SELECT ToWhenFrom, ToWhenTo FROM Tournament WHERE ToId=$tid")[0] ?? null;
    if (!$t) {
        return [];
    }
    $out = [];
    $d = strtotime((string)$t['ToWhenFrom']);
    $end = strtotime((string)$t['ToWhenTo']);
    for ($i = 0; $d && $d <= $end && $i < 31; $i++, $d = strtotime('+1 day', $d)) {
        $out[] = date('Y-m-d', $d);
    }
    return $out;
}
