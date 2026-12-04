<?php
/**
 * Smart planning — the competition programme as Ianseo prints it, made readable and editable.
 *
 * Reading: Ianseo's own Scheduler::GetSchedule() (Common/Lib/Fun_Scheduler.php), the very data its
 * "Programme" PDF prints: free texts (table Scheduler), qualification / elimination sessions
 * (DistanceInformation, with their warm-up), finals (FinSchedule / FinWarmup), round robin. Ianseo
 * already carries each "différé" (delay) to the following lines of the day; it is read as is.
 *
 * Writing, the same columns as Ianseo's Compétition ▸ Programmation page:
 *   - a free line (type Z): Scheduler, keyed by SchUID (SchDay, SchStart, SchOrder is the key of
 *     the table: SchOrder is moved to the end of a slot already taken);
 *   - a session (Q/E): DistanceInformation of one session × distance (DiDay, DiStart, DiDuration,
 *     DiShift, DiOptions; DiWarmStart / DiWarmDuration for its warm-up);
 *   - finals are planned in Ianseo or in the module Planif finales: read only here.
 * SchShift / DiShift: delay in minutes from this line to the end of the day, -1 ends it, NULL none.
 */

const SP_SHIFT_END = -1;

function sp_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function sp_csrf_token(): string
{
    if (empty($_SESSION['sp_csrf'])) {
        $_SESSION['sp_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['sp_csrf'];
}

function sp_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

/* ---------- pure helpers ---------- */

/** "7:5" / "07:05" / "0705" → "07:05"; anything else throws. */
function sp_clean_time(string $t): string
{
    $t = trim($t);
    if (preg_match('/^(\d{1,2})[:h]?(\d{2})$/', $t, $m) && (int)$m[1] < 24 && (int)$m[2] < 60) {
        return sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
    }
    throw new InvalidArgumentException('Heure invalide : « ' . $t . ' ».');
}

function sp_clean_day(string $d): string
{
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($d), $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return trim($d);
    }
    throw new InvalidArgumentException('Jour invalide.');
}

function sp_clean_duration($v): int
{
    $n = (int)$v;
    if ($n < 0 || $n > 24 * 60) {
        throw new InvalidArgumentException('Durée invalide.');
    }
    return $n;
}

/** null (no delay), -1 (end of the delay) or 1…600 minutes. */
function sp_clean_shift($v): ?int
{
    if ($v === null || $v === '' || (int)$v === 0) {
        return null;
    }
    $n = (int)$v;
    if ($n === SP_SHIFT_END || ($n > 0 && $n <= 600)) {
        return $n;
    }
    throw new InvalidArgumentException('Retard invalide.');
}

function sp_text($v, int $max = 255): string
{
    $s = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$v)));
    return mb_substr($s, 0, $max);
}

/** "08:15" + 180 → "11:15" (rolls over midnight). */
function sp_add_minutes(string $hm, int $min): string
{
    [$h, $m] = array_map('intval', explode(':', $hm));
    $t = (($h * 60 + $m + $min) % 1440 + 1440) % 1440;
    return sprintf('%02d:%02d', intdiv($t, 60), $t % 60);
}

/** 45 → "45 min", 180 → "3 h", 90 → "1 h 30". */
function sp_duration_label(int $min): string
{
    if ($min < 60) {
        return $min . ' min';
    }
    return intdiv($min, 60) . ' h' . ($min % 60 ? ' ' . sprintf('%02d', $min % 60) : '');
}

/**
 * Ianseo's schedule items (Date → group → time → session → distance → items) to the cards shown
 * and printed: one card per free line, per session (and its warm-up), per time of finals of one
 * kind; each with title, subtitle and its lines, as Ianseo's PDF prints them.
 */
function sp_cards(array $schedule, array $groups = []): array
{
    $cards = [];
    foreach ($schedule as $date => $sesGroups) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$date)) {
            continue; // sessions without a day: not in the printed programme either
        }
        foreach ($sesGroups as $sesGroup => $times) {
            ksort($times);
            foreach ($times as $time => $sessions) {
                foreach ($sessions as $session => $distances) {
                    foreach ($distances as $distance => $items) {
                        foreach ($items as $it) {
                            $it = (object)$it;
                            $type = (string)$it->Type;
                            $warm = !empty($it->Warmup);
                            $start = substr((string)$it->Start, 0, 5);
                            $dur = (int)$it->Duration;
                            $card = [
                                'day' => (string)$date,
                                'group' => (string)$sesGroup,
                                'start' => $start,
                                'dur' => $dur,
                                'end' => $dur ? sp_add_minutes($start, $dur) : '',
                                'shift' => (int)$it->Shift,
                                'type' => $type,
                                'warm' => $warm,
                                'uid' => (string)$it->UID,
                                'title' => strip_tags((string)$it->Title),
                                'sub' => strip_tags((string)$it->SubTitle),
                                'lines' => [],
                                'loc' => (string)($it->RowLocation ?? ''),
                            ];
                            if ($type === 'Z') {
                                $card['id'] = 'Z:' . $it->UID;
                                $card['kind'] = 'free';
                                $card['text'] = strip_tags((string)$it->Text);
                                if ($card['text'] !== '') {
                                    $card['lines'][] = ['t' => $card['text'], 'i' => false];
                                }
                                $card['targets'] = (string)($it->Target ?? '');
                                $cards[] = $card;
                                continue;
                            }
                            if ($type === 'Q' || $type === 'E') {
                                $card['kind'] = $warm ? 'warm' : 'session';
                                $card['session'] = (int)$it->Session;
                                $card['distance'] = (int)$it->Distance;
                                $card['id'] = $type . ':' . $it->Session . ':' . $it->Distance . ($warm ? ':W' : '');
                                $card['notes'] = (string)$it->Comments;
                                if ($warm) {
                                    $card['lines'][] = ['t' => $it->Comments ?: sp_warmup_label(), 'i' => true];
                                } else {
                                    if ($it->Comments) {
                                        $card['lines'][] = ['t' => (string)$it->Comments, 'i' => true];
                                    }
                                    $many = count($groups[$type][$session] ?? []) > 1;
                                    $card['lines'][] = ['t' => $many ? (string)$it->DistanceName : strip_tags((string)$it->Text), 'i' => false];
                                }
                                $cards[] = $card;
                                continue;
                            }
                            // finals, round robin, run archery: one card per time and title
                            $card['kind'] = $warm ? 'finwarm' : 'finals';
                            $line = trim(strip_tags((string)$it->Text) . ($it->Events !== '' ? ': ' . $it->Events : ''), ': ');
                            if ($warm) {
                                $line = $it->Comments ?: trim($line . ' ' . sp_warmup_label());
                            }
                            $key = $date . '|' . $sesGroup . '|' . $start . '|' . $dur . '|' . $card['title'] . '|' . ($warm ? 'W' : '');
                            $card['id'] = 'F:' . md5($key);
                            $found = false;
                            foreach ($cards as &$c) {
                                if (($c['id'] ?? '') === $card['id']) {
                                    if (!in_array($line, array_column($c['lines'], 't'), true)) {
                                        $c['lines'][] = ['t' => $line, 'i' => $warm];
                                    }
                                    $found = true;
                                    break;
                                }
                            }
                            unset($c);
                            if (!$found) {
                                $card['lines'][] = ['t' => $line, 'i' => $warm];
                                $cards[] = $card;
                            }
                        }
                    }
                }
            }
        }
    }
    usort($cards, fn($a, $b) => [$a['day'], $a['group'], $a['start']] <=> [$b['day'], $b['group'], $b['start']]);
    return $cards;
}

function sp_warmup_label(): string
{
    return function_exists('get_text') ? (string)get_text('WarmUp', 'Tournament') : 'Échauffement';
}

/* ---------- Ianseo data ---------- */

/** Every Scheduler row gets a SchUID, as Ianseo's own page does when it lists them. */
function sp_fill_uids(int $tid): void
{
    foreach (sp_rows("SELECT SchDay, SchStart, SchOrder FROM Scheduler WHERE SchTournament=$tid AND SchUID=''") as $r) {
        safe_w_sql("UPDATE IGNORE Scheduler SET SchUID='" . md5(uniqid((string)mt_rand(), true)) . "' WHERE SchTournament=$tid"
            . ' AND SchDay=' . StrSafe_DB($r['SchDay']) . ' AND SchStart=' . StrSafe_DB($r['SchStart']) . ' AND SchOrder=' . (int)$r['SchOrder']);
    }
}

function sp_program(int $tid): array
{
    sp_fill_uids($tid);
    require_once 'Common/Lib/Fun_Scheduler.php';
    $s = new Scheduler($tid);
    $cards = sp_cards($s->GetSchedule(), $s->Groups);

    // what each editable line declares (not the delay carried from above)
    $free = [];
    foreach (sp_rows("SELECT SchUID, SchShift, SchTitle, SchSubTitle, SchText, SchTargets FROM Scheduler WHERE SchTournament=$tid") as $r) {
        $free[$r['SchUID']] = $r;
    }
    $di = [];
    foreach (sp_rows("SELECT DiType, DiSession, DiDistance, DiShift, DiOptions FROM DistanceInformation WHERE DiTournament=$tid") as $r) {
        $di[$r['DiType'] . ':' . $r['DiSession'] . ':' . $r['DiDistance']] = $r;
    }
    foreach ($cards as &$c) {
        $c['own'] = null;
        if ($c['kind'] === 'free' && isset($free[$c['uid']])) {
            $r = $free[$c['uid']];
            $c['own'] = $r['SchShift'] === null ? null : (int)$r['SchShift'];
            $c['title'] = (string)$r['SchTitle'];
            $c['sub'] = (string)$r['SchSubTitle'];
            $c['text'] = (string)$r['SchText'];
            $c['targets'] = (string)$r['SchTargets'];
        } elseif ($c['kind'] === 'session' && isset($di[$c['type'] . ':' . $c['session'] . ':' . $c['distance']])) {
            $r = $di[$c['type'] . ':' . $c['session'] . ':' . $c['distance']];
            $c['own'] = $r['DiShift'] === null || (int)$r['DiShift'] === 0 ? null : (int)$r['DiShift'];
            $c['notes'] = (string)$r['DiOptions'];
        }
    }
    unset($c);
    return $cards;
}

/** Sessions (× distance) with no day or no time yet: Ianseo leaves them out of the programme. */
function sp_unscheduled(int $tid): array
{
    $out = [];
    foreach (sp_rows("SELECT DiType, DiSession, DiDistance, DiDay, DiStart, DiDuration, SesName
            FROM DistanceInformation
            INNER JOIN Session ON SesTournament=DiTournament AND SesOrder=DiSession AND SesType=DiType
            WHERE DiTournament=$tid AND DiType IN ('Q','E') AND (DiDay<'0001-01-01' OR DiDay IS NULL OR DiStart IS NULL OR DiStart='00:00:00')
            ORDER BY DiType, DiSession, DiDistance") as $r) {
        $out[] = [
            'type' => (string)$r['DiType'],
            'session' => (int)$r['DiSession'],
            'distance' => (int)$r['DiDistance'],
            'name' => (string)($r['SesName'] ?: 'Départ ' . $r['DiSession']),
            'dur' => (int)$r['DiDuration'],
        ];
    }
    return $out;
}

/** Competition days, then every other day that holds a line. */
function sp_days(int $tid, array $cards): array
{
    $t = sp_rows("SELECT ToWhenFrom, ToWhenTo FROM Tournament WHERE ToId=$tid")[0] ?? [];
    $days = [];
    if (!empty($t['ToWhenFrom']) && $t['ToWhenFrom'] > '0000-00-00') {
        $d = new DateTime($t['ToWhenFrom']);
        $to = new DateTime(max($t['ToWhenFrom'], $t['ToWhenTo'] ?: $t['ToWhenFrom']));
        for ($i = 0; $d <= $to && $i < 31; $i++, $d->modify('+1 day')) {
            $days[] = $d->format('Y-m-d');
        }
    }
    foreach ($cards as $c) {
        $days[] = $c['day'];
    }
    $days = array_values(array_unique($days));
    sort($days);
    return $days;
}

function sp_tournament(int $tid): array
{
    $t = sp_rows("SELECT ToCode, ToName, ToWhere, ToWhenFrom, ToWhenTo FROM Tournament WHERE ToId=$tid")[0] ?? [];
    return [
        'code' => (string)($t['ToCode'] ?? ''),
        'name' => (string)($t['ToName'] ?? ''),
        'where' => (string)($t['ToWhere'] ?? ''),
        'from' => (string)($t['ToWhenFrom'] ?? ''),
        'to' => (string)($t['ToWhenTo'] ?? ''),
    ];
}

/* ---------- writing ---------- */

/** A free line: new (no uid) or changed. Returns its SchUID. */
function sp_free_save(int $tid, array $in): string
{
    $day = sp_clean_day((string)($in['day'] ?? ''));
    $start = sp_clean_time((string)($in['start'] ?? ''));
    $dur = sp_clean_duration($in['dur'] ?? 0);
    $title = sp_text($in['title'] ?? '');
    $sub = sp_text($in['sub'] ?? '');
    $text = sp_text($in['text'] ?? '');
    $shift = sp_clean_shift($in['shift'] ?? null);
    if ($title === '' && $sub === '' && $text === '') {
        throw new InvalidArgumentException('Donnez au moins un titre.');
    }
    $uid = preg_replace('/[^a-f0-9]/', '', (string)($in['uid'] ?? ''));
    $cur = $uid ? (sp_rows("SELECT SchDay, SchStart, SchOrder FROM Scheduler WHERE SchTournament=$tid AND SchUID=" . StrSafe_DB($uid))[0] ?? null) : null;
    if ($uid && !$cur) {
        throw new InvalidArgumentException('Cette ligne n’existe plus : rechargez la page.');
    }
    $set = 'SchDay=' . StrSafe_DB($day) . ', SchStart=' . StrSafe_DB($start . ':00') . ", SchDuration=$dur"
        . ', SchTitle=' . StrSafe_DB($title) . ', SchSubTitle=' . StrSafe_DB($sub) . ', SchText=' . StrSafe_DB($text)
        . ', SchShift=' . ($shift === null ? 'NULL' : $shift) . ', SchTimestamp=NOW()';
    $sameSlot = $cur && $cur['SchDay'] === $day && substr($cur['SchStart'], 0, 5) === $start;
    if (!$sameSlot) {
        $max = sp_rows("SELECT MAX(SchOrder) m FROM Scheduler WHERE SchTournament=$tid AND SchDay=" . StrSafe_DB($day) . ' AND SchStart=' . StrSafe_DB($start . ':00'))[0]['m'] ?? null;
        $set .= ', SchOrder=' . ($max === null ? 1 : min(255, (int)$max + 1));
    }
    if ($cur) {
        safe_w_sql("UPDATE Scheduler SET $set WHERE SchTournament=$tid AND SchUID=" . StrSafe_DB($uid));
        return $uid;
    }
    $uid = md5(uniqid((string)mt_rand(), true));
    safe_w_sql("INSERT INTO Scheduler SET SchTournament=$tid, SchUID='$uid', SchTargets='', SchLink='', SchLocation='', $set");
    return $uid;
}

function sp_free_delete(int $tid, string $uid): void
{
    $uid = preg_replace('/[^a-f0-9]/', '', $uid);
    if ($uid === '') {
        throw new InvalidArgumentException('Ligne inconnue.');
    }
    safe_w_sql("DELETE FROM Scheduler WHERE SchTournament=$tid AND SchUID=" . StrSafe_DB($uid));
}

/** A session × distance (or its warm-up): day, times, delay, notes. */
function sp_session_save(int $tid, array $in): void
{
    $type = (string)($in['type'] ?? '');
    if (!in_array($type, ['Q', 'E'], true)) {
        throw new InvalidArgumentException('Départ inconnu.');
    }
    $ses = (int)($in['session'] ?? 0);
    $dist = (int)($in['distance'] ?? 0);
    $where = "DiTournament=$tid AND DiType='$type' AND DiSession=$ses AND DiDistance=$dist";
    if (!sp_rows("SELECT 1 FROM DistanceInformation WHERE $where")) {
        throw new InvalidArgumentException('Ce départ n’existe plus : rechargez la page.');
    }
    $day = !empty($in['warm']) ? '' : sp_clean_day((string)($in['day'] ?? ''));
    $start = sp_clean_time((string)($in['start'] ?? ''));
    $dur = sp_clean_duration($in['dur'] ?? 0);
    if (!empty($in['warm'])) {
        // the warm-up shares the day of its session: only its time and length change
        safe_w_sql('UPDATE DistanceInformation SET DiWarmStart=' . StrSafe_DB($start . ':00') . ", DiWarmDuration=$dur WHERE $where");
        return;
    }
    $shift = sp_clean_shift($in['shift'] ?? null);
    safe_w_sql('UPDATE DistanceInformation SET DiDay=' . StrSafe_DB($day) . ', DiStart=' . StrSafe_DB($start . ':00') . ", DiDuration=$dur"
        . ', DiShift=' . ($shift === null ? 'NULL' : $shift) . ', DiOptions=' . StrSafe_DB(sp_text($in['notes'] ?? '', 1000)) . " WHERE $where");
}
