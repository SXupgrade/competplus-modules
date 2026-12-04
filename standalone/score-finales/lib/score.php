<?php
/**
 * Score finales — the finals on a field view: one time slot at a time, the matches stand at their
 * targets and are scored end by end. What is written is what Ianseo's own table view
 * (Final/Individual/InsertPoint2.php, Final/Team/InsertPoint2.php) writes, and Ianseo's own engine
 * (move2NextPhase / move2NextPhaseTeam) then decides the winner and moves it on.
 *
 * Ianseo's model:
 *   - a match is a pair of MatchNo (2k, 2k+1) in Finals (individual, Fin…) or TeamFinals (Tf…);
 *     grid phase p holds MatchNo 2p … 4p-1, the final 0-1 and the bronze final 2-3;
 *   - end scores in FinSetPoints ("28|27|…") and their sum in FinScore; in the set system Ianseo
 *     derives the set points (FinSetPointsByEnd, FinSetScore, FinWinnerSet) from them;
 *   - shoot-off: FinTieBreak (arrow letters), FinTbDecoded, FinTbClosest;
 *   - FinTie 2 = bye, FinIrmType 5 = DNF, FinWinLose 1 = winner.
 * Times and targets come from FinSchedule (written by Ianseo or by the Planif finales module).
 */

const SF_PAD = 4;

function sf_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function sf_csrf_token(): string
{
    if (empty($_SESSION['sf_csrf'])) {
        $_SESSION['sf_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['sf_csrf'];
}

function sf_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

/* ---------- pure rules ---------- */

function sf_value_first(int $start): int
{
    return [48 => 64, 24 => 32, 14 => 16, 12 => 16, 7 => 8][$start] ?? $start;
}

function sf_phase_label(int $start, int $grid): string
{
    if ($grid === 0) return 'Finale';
    if ($grid === 1) return 'Petite finale';
    $name = $grid;
    if ($start === 48 && $grid === 64) $name = 48;
    elseif (($start === 48 || $start === 24) && $grid === 32) $name = 24;
    elseif (in_array($start, [14, 12], true) && $grid === 16) $name = $start;
    elseif ($start === 7 && $grid === 8) $name = 7;
    return '1/' . $name;
}

/** Grid phase of a MatchNo (Ianseo's getPhase): 0-1 final, 2-3 bronze, else 2p … 4p-1 → p. */
function sf_grid_of(int $m): int
{
    if ($m < 2) return 0;
    if ($m < 4) return 1;
    $p = 1;
    while (4 * $p <= $m) {
        $p *= 2;
    }
    return $p;
}

/**
 * End totals as typed: up to $ends values, '' for an end not shot yet. Trailing blanks go;
 * a value must be a whole number from 0 to $maxEnd.
 */
function sf_ends(array $raw, int $ends, int $maxEnd): array
{
    if (count($raw) > $ends) {
        throw new InvalidArgumentException('Trop de volées.');
    }
    $out = [];
    foreach (array_values($raw) as $v) {
        $v = trim((string)$v);
        if ($v === '') {
            $out[] = '';
            continue;
        }
        if (!ctype_digit($v) || (int)$v > $maxEnd) {
            throw new InvalidArgumentException("Volée impossible : $v (maximum $maxEnd).");
        }
        $out[] = (int)$v;
    }
    while ($out && end($out) === '') {
        array_pop($out);
    }
    return $out;
}

/**
 * Set points of a match, as Ianseo's move2NextPhase counts them: 2 for the higher end, 1 each
 * when equal (both shot), nothing for an end one side has not shot.
 * → [setScoreA, setScoreB, byEndA, byEndB, endsWonA, endsWonB]
 */
function sf_sets(array $a, array $b): array
{
    $sa = $sb = $wa = $wb = 0;
    $pa = $pb = [];
    $n = min(count($a), count($b));
    for ($i = 0; $i < $n; $i++) {
        $x = $a[$i];
        $y = $b[$i];
        if ($x === '' || $y === '') {
            $pa[] = $pb[] = 0;
            continue;
        }
        if ($x > $y) {
            $sa += 2; $wa++; $pa[] = 2; $pb[] = 0;
        } elseif ($x < $y) {
            $sb += 2; $wb++; $pa[] = 0; $pb[] = 2;
        } else {
            $sa++; $sb++; $pa[] = 1; $pb[] = 1;
        }
    }
    return [$sa, $sb, $pa, $pb, $wa, $wb];
}

/**
 * Where a match stands from its ends: 'todo' (nothing shot), 'live', 'so' (tied after the last
 * end: shoot-off), 'done' (decided without a shoot-off). $mode 1 = sets, 0 = cumulative.
 * $irmA / $irmB: an archer out (DNF…) decides the match.
 */
function sf_stage(int $mode, int $ends, array $a, array $b, int $irmA = 0, int $irmB = 0): string
{
    if ($irmA || $irmB) {
        return 'done';
    }
    $filled = fn(array $e): int => count(array_filter($e, fn($v) => $v !== ''));
    if (!$filled($a) && !$filled($b)) {
        return 'todo';
    }
    if ($mode === 1) {
        [$sa, $sb] = sf_sets($a, $b);
        if ($sa > $ends || $sb > $ends) {
            return 'done';
        }
        return $filled($a) === $ends && $filled($b) === $ends ? 'so' : 'live';
    }
    if ($filled($a) === $ends && $filled($b) === $ends) {
        return array_sum(array_filter($a, 'is_int')) === array_sum(array_filter($b, 'is_int')) ? 'so' : 'done';
    }
    return 'live';
}

/**
 * A final result typed alone (set points in the set system, total in cumulative): '' or a whole
 * number from 0 to $max.
 */
function sf_res($raw, int $max)
{
    $v = trim((string)$raw);
    if ($v === '') {
        return '';
    }
    if (!ctype_digit($v) || (int)$v > $max) {
        throw new InvalidArgumentException("Résultat impossible : $v (maximum $max).");
    }
    return (int)$v;
}

/**
 * Where a match typed as a result only stands. In the set system a one-point gap with shoot-off
 * arrows is a shoot-off already counted (5-5 then 6-5): Ianseo has to decide it again.
 */
function sf_stage_res(int $mode, $a, $b, int $irmA = 0, int $irmB = 0, bool $tb = false): string
{
    if ($irmA || $irmB) {
        return 'done';
    }
    if ($a === '' && $b === '') {
        return 'todo';
    }
    if ($a === '' || $b === '') {
        return 'live';
    }
    if ($a === $b || ($mode === 1 && $tb && abs($a - $b) === 1)) {
        return 'so';
    }
    return 'done';
}

/** Shoot-off arrows as typed ("X", "10", "m"…) → the printable values of the target, upper case. */
function sf_so(array $raw, array $prints, int $max): array
{
    $out = [];
    foreach (array_values($raw) as $v) {
        $v = strtoupper(trim((string)$v));
        if ($v === '') {
            continue;
        }
        if (!in_array($v, $prints, true)) {
            throw new InvalidArgumentException("Flèche de barrage inconnue : $v.");
        }
        $out[] = $v;
    }
    if (count($out) > $max) {
        throw new InvalidArgumentException('Trop de flèches de barrage.');
    }
    return $out;
}

/* ---------- Ianseo data ---------- */

/** Arrows of the target of an event (letter, value, print), and the end parameters of a phase. */
function sf_params(string $ev, int $team, int $grid, int $m): array
{
    static $cache = [];
    $k = "$team|$ev|$grid";
    if (isset($cache[$k])) {
        return $cache[$k];
    }
    $p = getEventArrowsParams($ev, $grid, $team);
    $max = GetMaxScores($ev, $m, $team);
    $arrows = [];
    foreach ((array)($max['Arrows'] ?? []) as $letter => $a) {
        $print = strtoupper(trim((string)($a['print'] ?? '')));
        if ($print !== '') {
            $arrows[] = ['l' => (string)$letter, 'v' => (int)$a['value'], 'p' => $print];
        }
    }
    usort($arrows, fn($x, $y) => [$y['v'], $y['p'] === 'X' ? 1 : 0] <=> [$x['v'], $x['p'] === 'X' ? 1 : 0]);
    return $cache[$k] = [
        'mode' => (int)($p->EvMatchMode ?? 0),
        'ends' => (int)$p->ends,
        'arrows' => (int)$p->arrows,
        'so' => max(1, (int)$p->so),
        'maxEnd' => (int)($max['MaxEnd'] ?? ((int)$p->arrows * 10)),
        'target' => $arrows,
    ];
}

function sf_split(string $s): array
{
    if (trim(str_replace('|', '', $s)) === '') {
        return [];
    }
    return array_map(fn($v) => trim($v) === '' ? '' : (int)$v, explode('|', $s));
}

/** Every finals match of the competition, individual and team, with where and when it is shot. */
function sf_matches(int $tid): array
{
    if ($tid <= 0) {
        return [];
    }
    require_once 'Common/Lib/ArrTargets.inc.php';
    require_once 'Common/Lib/Fun_Phases.inc.php';
    $sides = [];
    foreach ([0, 1] as $team) {
        $X = $team ? 'Tf' : 'Fin';
        $who = $team
            ? "CONCAT(IFNULL(CoName,''), IF(TfSubTeam>1, CONCAT(' (',TfSubTeam,')'), '')) AS who, IFNULL(CoCode,'') AS club, TfTeam AS id"
            : "TRIM(CONCAT(UPPER(IFNULL(EnFirstName,'')),' ',IFNULL(EnName,''))) AS who, IFNULL(CoName,'') AS club, FinAthlete AS id";
        $join = $team
            ? 'LEFT JOIN Countries ON CoId=TfTeam AND TfTeam>0'
            : 'LEFT JOIN Entries ON EnId=FinAthlete AND FinAthlete>0 LEFT JOIN Countries ON CoId=EnCountry';
        $tbl = $team ? 'TeamFinals' : 'Finals';
        foreach (sf_rows("SELECT {$X}Event AS ev, {$X}MatchNo AS m, {$X}Score AS score, {$X}SetScore AS sets,
                {$X}SetPoints AS ends, {$X}Tie AS tie, {$X}Tiebreak AS tb, {$X}TbClosest AS cl, {$X}IrmType AS irm,
                {$X}WinLose AS win, {$X}Arrowstring AS arrows, $who,
                EvEventName, EvFinalFirstPhase, EvCodeParent, EvProgr, FSTarget, FSLetter, FSScheduledDate, FSScheduledTime
            FROM $tbl
            INNER JOIN Events ON EvCode={$X}Event AND EvTournament={$X}Tournament AND EvTeamEvent=$team
            $join
            LEFT JOIN FinSchedule ON FSTournament={$X}Tournament AND FSEvent={$X}Event AND FSTeamEvent=$team AND FSMatchNo={$X}MatchNo
            WHERE {$X}Tournament=$tid AND EvFinalFirstPhase>0 AND EvElimType<>5") as $r) {
            $sides[$team . '|' . $r['ev']][(int)$r['m']] = $r;
        }
    }
    $out = [];
    foreach ($sides as $evKey => $rows) {
        [$team, $ev] = explode('|', $evKey, 2);
        $team = (int)$team;
        foreach ($rows as $m => $a) {
            if ($m % 2 !== 0 || !isset($rows[$m + 1])) {
                continue;
            }
            $b = $rows[$m + 1];
            $grid = sf_grid_of($m);
            $start = (int)$a['EvFinalFirstPhase'];
            if ($grid > sf_value_first($start)) {
                continue;
            }
            if (((int)$a['tie'] === 2 && !(int)$b['id']) || ((int)$b['tie'] === 2 && !(int)$a['id'])) {
                continue; // bye: nothing to shoot
            }
            $date = (string)($a['FSScheduledDate'] ?: $b['FSScheduledDate']);
            $time = substr((string)($a['FSScheduledTime'] ?: $b['FSScheduledTime']), 0, 5);
            if ($date === '0000-00-00') {
                $date = '';
            }
            if ($time === '00:00' && $date === '') {
                $time = '';
            }
            $tgt = fn($r) => ['t' => (int)$r['FSTarget'], 'l' => strtoupper(substr((string)$r['FSLetter'], SF_PAD, 1))];
            $hasPeople = (int)$a['id'] > 0 || (int)$b['id'] > 0;
            if (!$hasPeople && !(int)$a['FSTarget'] && $time === '') {
                continue; // a later match nobody is in yet, not scheduled either
            }
            $p = sf_params($ev, $team, $grid, $m);
            $side = fn($r) => [
                'id' => (int)$r['id'],
                'name' => trim((string)$r['who']),
                'club' => (string)$r['club'],
                'ends' => sf_split((string)$r['ends']),
                'tb' => sf_tb_prints((string)$r['tb'], $p['target']),
                'cl' => (int)$r['cl'] ? 1 : 0,
                'irm' => (int)$r['irm'],
                'win' => (int)$r['win'] ? 1 : 0,
                'score' => (int)$r['score'],
                'sets' => (int)$r['sets'],
                'arrows' => trim((string)$r['arrows']) !== '',
            ];
            $out[] = [
                'key' => "$team|$ev|$m",
                'team' => $team,
                'ev' => $ev,
                'evName' => (string)$a['EvEventName'],
                'parent' => (string)$a['EvCodeParent'],
                'progr' => (int)$a['EvProgr'],
                'm' => $m,
                'grid' => $grid,
                'phase' => sf_phase_label($start, $grid),
                'date' => $date,
                'time' => $time,
                'at' => [$tgt($a), $tgt($b)],
                'p' => $p,
                'a' => $side($a),
                'b' => $side($b),
            ];
        }
    }
    usort($out, fn($x, $y) => [$x['date'], $x['time'], $x['at'][0]['t'] ?: 9999, $x['team'], $x['progr'], $x['ev'], -$x['grid'], $x['m']]
        <=> [$y['date'], $y['time'], $y['at'][0]['t'] ?: 9999, $y['team'], $y['progr'], $y['ev'], -$y['grid'], $y['m']]);
    return $out;
}

/** FinTieBreak letters → the prints shown to the scorer. */
function sf_tb_prints(string $tb, array $target): array
{
    $map = [];
    foreach ($target as $a) {
        $map[$a['l']] = $a['p'];
    }
    $out = [];
    foreach (str_split(rtrim($tb)) as $ch) {
        if ($ch === '' || $ch === ' ') {
            continue;
        }
        $out[] = $map[$ch] ?? '?';
    }
    return $out;
}

/**
 * Writes one match as typed, the way Ianseo's table view does, then lets Ianseo decide it:
 * $in = ['team'=>0|1, 'ev'=>code, 'm'=>even MatchNo, 'a'=>side, 'b'=>side],
 * side = ['ends'=>[…], 'tb'=>[prints], 'cl'=>0|1, 'irm'=>0|5].
 */
function sf_save(int $tid, array $in): void
{
    require_once 'Final/Fun_ChangePhase.inc.php';
    require_once 'Common/Lib/ArrTargets.inc.php';
    require_once 'Common/Lib/Fun_Phases.inc.php';
    $team = (int)($in['team'] ?? 0) ? 1 : 0;
    $ev = (string)($in['ev'] ?? '');
    $m = (int)($in['m'] ?? -1);
    if ($ev === '' || $m < 0 || $m % 2) {
        throw new InvalidArgumentException('Match inconnu.');
    }
    $X = $team ? 'Tf' : 'Fin';
    $tbl = $team ? 'TeamFinals' : 'Finals';
    $evSql = StrSafe_DB($ev);
    $now = [];
    foreach (sf_rows("SELECT {$X}MatchNo AS m, {$X}Tie AS tie, {$X}WinLose AS win, {$X}Arrowstring AS arrows,
            " . ($team ? 'TfTeam' : 'FinAthlete') . " AS id
        FROM $tbl INNER JOIN Events ON EvCode={$X}Event AND EvTournament={$X}Tournament AND EvTeamEvent=$team
        WHERE {$X}Tournament=$tid AND {$X}Event=$evSql AND {$X}MatchNo IN ($m, " . ($m + 1) . ')') as $r) {
        $now[(int)$r['m']] = $r;
    }
    if (count($now) !== 2) {
        throw new InvalidArgumentException('Match inconnu.');
    }
    if (!(int)$now[$m]['id'] || !(int)$now[$m + 1]['id']) {
        throw new InvalidArgumentException('Les deux adversaires ne sont pas encore connus.');
    }
    if (trim($now[$m]['arrows'] . $now[$m + 1]['arrows']) !== '') {
        throw new InvalidArgumentException('Ce match est saisi flèche par flèche dans Ianseo : corrigez-le là-bas.');
    }
    $grid = sf_grid_of($m);
    $p = sf_params($ev, $team, $grid, $m);
    $prints = array_column($p['target'], 'p');
    $letter = [];
    foreach ($p['target'] as $a) {
        $letter[$a['p']] = $a['l'];
    }
    $res = ($in['mode'] ?? 'ends') === 'res';
    $sides = [];
    foreach (['a' => $m, 'b' => $m + 1] as $k => $mm) {
        $s = (array)($in[$k] ?? []);
        $irm = (int)($s['irm'] ?? 0);
        if (!in_array($irm, [0, 5], true)) {
            throw new InvalidArgumentException('Seul l’abandon (DNF) se saisit ici.');
        }
        $sides[$k] = [
            'mm' => $mm,
            'res' => $res ? sf_res($s['res'] ?? '', $p['mode'] === 1 ? 2 * $p['ends'] + 1 : $p['ends'] * $p['maxEnd']) : '',
            'ends' => sf_ends((array)($s['ends'] ?? []), $p['ends'], $p['maxEnd']),
            'tb' => sf_so((array)($s['tb'] ?? []), $prints, 3 * $p['so'] * 3),
            'cl' => (int)($s['cl'] ?? 0) ? 1 : 0,
            'irm' => $irm,
        ];
    }
    $A = $sides['a'];
    $B = $sides['b'];
    if ($res) {
        $A['ends'] = $B['ends'] = $sides['a']['ends'] = $sides['b']['ends'] = [];
        $stage = sf_stage_res($p['mode'], $A['res'], $B['res'], $A['irm'], $B['irm'], $A['tb'] && $B['tb']);
        // 6-5 after a shoot-off: written back as 5-5, Ianseo adds the point to the winner again
        if ($p['mode'] === 1 && $stage === 'so' && $A['res'] !== $B['res']) {
            $sides['a']['res'] = $sides['b']['res'] = min($A['res'], $B['res']);
        }
    } else {
        $stage = sf_stage($p['mode'], $p['ends'], $A['ends'], $B['ends'], $A['irm'], $B['irm']);
    }
    [$sa, $sb, $pa, $pb, $wa, $wb] = sf_sets($A['ends'], $B['ends']);
    $setOf = ['a' => [$sa, $pa, $wa], 'b' => [$sb, $pb, $wb]];
    $stamp = StrSafe_DB(date('Y-m-d H:i:s'));
    foreach ($sides as $k => $s) {
        $score = array_sum(array_filter($s['ends'], 'is_int'));
        $tbLetters = implode('', array_map(fn($v) => $letter[$v], $s['tb']));
        $dec = [];
        foreach (array_chunk($s['tb'], $p['so']) as $chunk) {
            $dec[] = array_sum(array_map(fn($v) => (int)($p['target'][array_search($v, $prints, true)]['v'] ?? 0), $chunk));
        }
        $set = "{$X}SetPoints=" . StrSafe_DB(implode('|', $s['ends'])) . ", {$X}Score=$score,
            {$X}TieBreak=" . StrSafe_DB($tbLetters) . ", {$X}TbClosest={$s['cl']},
            {$X}TbDecoded=" . StrSafe_DB($dec ? implode(',', $dec) . ($s['cl'] ? '+' : '') : '') . ",
            {$X}IrmType={$s['irm']}, {$X}Tie=0, {$X}WinLose=0, {$X}DateTime=$stamp";
        if ($res) {
            $r = (int)$s['res'];
            $set .= $p['mode'] === 1
                ? ", {$X}SetScore=$r, {$X}Score=0, {$X}SetPointsByEnd='', {$X}WinnerSet=0"
                : ", {$X}Score=$r";
        } elseif ($p['mode'] === 1) {
            [$ss, $byEnd, $won] = $setOf[$k];
            $set .= ", {$X}SetScore=$ss, {$X}SetPointsByEnd=" . StrSafe_DB(implode('|', $byEnd)) . ", {$X}WinnerSet=$won";
        }
        safe_w_sql("UPDATE $tbl SET $set WHERE {$X}Tournament=$tid AND {$X}Event=$evSql AND {$X}MatchNo={$s['mm']}");
    }
    // An archer who retires (DNF) keeps a rank in Ianseo and gives no automatic bye: as in Ianseo's
    // table view, the opponent is then marked as winning by bye (Tie 2).
    if ($A['irm'] xor $B['irm']) {
        $mm = $A['irm'] ? $B['mm'] : $A['mm'];
        safe_w_sql("UPDATE $tbl SET {$X}Tie=2 WHERE {$X}Tournament=$tid AND {$X}Event=$evSql AND {$X}MatchNo=$mm");
    }
    // Ianseo decides: set points, shoot-off, winner, next phase. Only once the match is over (or
    // was over before this correction), so that a match being shot moves nobody on.
    $wasOver = (int)$now[$m]['win'] || (int)$now[$m + 1]['win'];
    if ($stage === 'done' || $stage === 'so' || $wasOver) {
        if ($team) {
            move2NextPhaseTeam(null, $ev, $m, $tid);
        } else {
            move2NextPhase(null, $ev, $m, $tid);
        }
    }
}
