<?php
/**
 * Result'Anseo — reads and writes Ianseo's own tables, through Ianseo's own functions wherever
 * Ianseo has one, so that every screen of Ianseo sees what this module enters:
 *
 *   entries        Participants/lib.php saveField() (same as Ianseo's participant grid),
 *                  Common/Globals.inc.php deleteArcher()
 *   départs        Tournament/Fun_ManSessions.inc.php updateSession()
 *   targets        Qualifications QuSession / QuTarget / QuLetter + QuTargetNo
 *                  (CONCAT(session, LPAD(target, 3, '0'), letter), as Ianseo's drag & drop screen)
 *   scores         Qualifications QuD<n>Score / Gold / Xnine and totals, then the same ranking
 *                  sequence as Qualification/UpdateQuals.php (CalcQualRank, MakeTeams, Abs ranks)
 *   staff          TournamentInvolved
 *
 * It stores nothing of its own. Money stays in the Greffe's cash desk (module "greffe"), read
 * only, when that module is installed.
 */

const RA_MAX_DIST = 8;

function ra_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function ra_csrf_token(): string
{
    if (empty($_SESSION['ra_csrf'])) {
        $_SESSION['ra_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['ra_csrf'];
}

function ra_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

function ra_one(string $sql): ?array
{
    return ra_rows($sql)[0] ?? null;
}

function ra_fail(string $message): void
{
    throw new InvalidArgumentException($message);
}

/** Ianseo rights, area by area (no redirect: the API answers with a message instead). */
function ra_levels(): array
{
    $lvl = fn($feature, $sub) => (int)checkFullACL($feature, $sub, AclReadOnly, false);
    return [
        'competition' => $lvl(AclCompetition, 'cData'),
        'entries' => $lvl(AclParticipants, 'pEntries'),
        'targets' => $lvl(AclParticipants, 'pTarget'),
        'scores' => $lvl(AclQualification, ''),
    ];
}

function ra_require(string $area, ?int $blockBit = null): void
{
    $labels = ['competition' => 'Compétition', 'entries' => 'Participants', 'targets' => 'Participants (cibles)', 'scores' => 'Qualifications'];
    if ((ra_levels()[$area] ?? 0) < AclReadWrite) {
        throw new RuntimeException('Votre compte Ianseo n’a pas le droit de modifier cette partie (droit « ' . $labels[$area] . ' »).', 403);
    }
    if ($blockBit !== null && IsBlocked($blockBit)) {
        throw new RuntimeException('Cette partie de la compétition est verrouillée dans Ianseo (Compétition › Verrouillage).', 423);
    }
}

// ── Reading ────────────────────────────────────────────────────────────────

function ra_tournament(int $tid): array
{
    $t = ra_one("SELECT ToId, ToCode, ToName, ToWhere, ToVenue, ToWhenFrom, ToWhenTo, ToCommitee, ToComDescr, ToType, ToTypeName, ToLocRule, ToTypeSubRule, ToNumDist, ToNumSession, ToGolds, ToXNine, ToMaxDistScore, ToIocCode, ToElabTeam, ToCurrency FROM Tournament WHERE ToId=" . (int)$tid);
    if (!$t) {
        ra_fail('Compétition introuvable.');
    }
    return $t;
}

function ra_sessions(int $tid): array
{
    $out = [];
    foreach (ra_rows("SELECT SesOrder, SesName, SesTar4Session, SesAth4Target, SesFirstTarget, SesDtStart FROM Session WHERE SesTournament=" . (int)$tid . " AND SesType='Q' ORDER BY SesOrder") as $s) {
        $out[] = [
            'order' => (int)$s['SesOrder'],
            'name' => (string)$s['SesName'],
            'targets' => (int)$s['SesTar4Session'],
            'perTarget' => (int)$s['SesAth4Target'],
            'first' => max(1, (int)$s['SesFirstTarget']),
            'start' => (string)$s['SesDtStart'],
        ];
    }
    return $out;
}

/** Same query and order as Ianseo's getTargets() (Participants/getRows.php): first = default face. */
function ra_faces(int $tid): array
{
    $t = (int)$tid;
    $out = [];
    $rs = safe_r_sql("SELECT DivId, ClId, TfId, TfName, TfDefault
        FROM Divisions
        INNER JOIN Classes ON DivTournament=ClTournament AND DivAthlete=ClAthlete
        INNER JOIN TargetFaces Tf ON DivTournament=TfTournament AND IF(TfRegExp>'', CONCAT(TRIM(DivId),TRIM(ClId)) REGEXP TfRegExp, CONCAT(TRIM(DivId),TRIM(ClId)) LIKE TfClasses)
        WHERE DivTournament=$t AND DivAthlete='1' AND (ClDivisionsAllowed='' OR FIND_IN_SET(DivId, ClDivisionsAllowed))
        ORDER BY DivViewOrder, ClViewOrder, TfDefault DESC, TfRegExp>'' DESC, CONCAT(TRIM(DivId),TRIM(ClId)) = TfClasses DESC,
            LEFT(TfClasses,1)!='_' AND LEFT(TfClasses,1)!='%' DESC, LEFT(TfClasses,1)='_' DESC, TfClasses DESC, TfClasses='%'");
    while ($rs && ($r = safe_fetch($rs))) {
        $key = $r->DivId . '|' . $r->ClId;
        if (!$r->TfDefault || empty($out[$key])) {
            $out[$key][] = ['id' => (int)$r->TfId, 'name' => get_text($r->TfName, 'Tournament', '', true)];
        }
    }
    return $out;
}

/** Distance labels per division+class, from TournamentDistances (most specific pattern first). */
function ra_distances(int $tid, int $numDist): array
{
    $t = (int)$tid;
    $cols = [];
    for ($i = 1; $i <= max(1, min(RA_MAX_DIST, $numDist)); $i++) {
        $cols[] = "Td$i";
    }
    $out = [];
    $rs = safe_r_sql("SELECT DivId, ClId, " . implode(', ', $cols) . "
        FROM Divisions INNER JOIN Classes ON DivTournament=ClTournament AND DivAthlete=ClAthlete
        INNER JOIN TournamentDistances ON TdTournament=DivTournament AND CONCAT(TRIM(DivId),TRIM(ClId)) LIKE TdClasses
        WHERE DivTournament=$t AND DivAthlete='1'
        ORDER BY DivId, ClId, LENGTH(TdClasses) DESC, TdClasses DESC");
    while ($rs && ($r = safe_fetch($rs))) {
        $key = $r->DivId . '|' . $r->ClId;
        if (isset($out[$key])) {
            continue;
        }
        $list = [];
        foreach ($cols as $c) {
            $list[] = (string)$r->$c;
        }
        $out[$key] = $list;
    }
    return $out;
}

function ra_entries(int $tid, int $numDist): array
{
    $t = (int)$tid;
    $dist = [];
    for ($i = 1; $i <= max(1, min(RA_MAX_DIST, $numDist)); $i++) {
        $dist[] = "q.QuD{$i}Score AS s$i, q.QuD{$i}Gold AS g$i, q.QuD{$i}Xnine AS x$i, q.QuD{$i}Rank AS r$i";
    }
    $out = [];
    foreach (ra_rows("SELECT e.EnId, e.EnCode, e.EnName, e.EnFirstName, e.EnSex, e.EnDob, e.EnDivision, e.EnClass, e.EnAgeClass, e.EnStatus, e.EnPays,
            e.EnTargetFace, e.EnCountry, e.EnIndClEvent, e.EnTeamClEvent, c.CoCode, c.CoName, c.CoNameComplete,
            q.QuSession, q.QuTarget, q.QuLetter, q.QuTargetNo, q.QuScore, q.QuGold, q.QuXnine, q.QuClRank, q.QuHits, " . implode(', ', $dist) . "
        FROM Entries e
        INNER JOIN Qualifications q ON q.QuId=e.EnId
        LEFT JOIN Countries c ON c.CoId=e.EnCountry AND c.CoTournament=e.EnTournament
        WHERE e.EnTournament=$t AND e.EnAthlete=1
        ORDER BY e.EnName, e.EnFirstName") as $r) {
        $d = [];
        for ($i = 1; $i <= count($dist); $i++) {
            $d[] = ['s' => (int)$r["s$i"], 'g' => (int)$r["g$i"], 'x' => (int)$r["x$i"], 'rank' => (int)$r["r$i"]];
        }
        $out[] = [
            'id' => (int)$r['EnId'],
            'code' => (string)$r['EnCode'],
            'name' => (string)$r['EnName'],
            'firstName' => (string)$r['EnFirstName'],
            'sex' => (int)$r['EnSex'],
            'dob' => (string)$r['EnDob'] !== '0000-00-00' ? (string)$r['EnDob'] : '',
            'division' => (string)$r['EnDivision'],
            'cls' => (string)$r['EnClass'],
            'ageCls' => (string)$r['EnAgeClass'],
            'status' => (int)$r['EnStatus'],
            'pays' => (int)$r['EnPays'],
            'face' => (int)$r['EnTargetFace'],
            'countryId' => (int)$r['EnCountry'],
            'clubCode' => (string)($r['CoCode'] ?? ''),
            'club' => (string)($r['CoNameComplete'] ?? '') !== '' ? (string)$r['CoNameComplete'] : (string)($r['CoName'] ?? ''),
            'session' => (int)$r['QuSession'],
            'target' => (int)$r['QuTarget'],
            'letter' => (string)$r['QuLetter'],
            'score' => (int)$r['QuScore'],
            'gold' => (int)$r['QuGold'],
            'xnine' => (int)$r['QuXnine'],
            'rank' => (int)$r['QuClRank'],
            'dist' => $d,
        ];
    }
    return $out;
}

/** Tariff and payment of each départ from the Greffe's cash desk, when that module is installed. */
function ra_greffe(int $tid): ?array
{
    $lib = dirname(__DIR__, 2) . '/greffe/lib/greffe.php';
    if (!is_file($lib)) {
        return null;
    }
    try {
        require_once $lib;
        if (!function_exists('grf_bundle')) {
            return null;
        }
        $bundle = grf_bundle($tid);
        $ledger = \CompetplusModules\Greffe\Ledger::build($bundle);
        $byEntry = [];
        foreach ($ledger['people'] ?? [] as $person) {
            foreach ($person['departures'] ?? [] as $dep) {
                $byEntry[(int)$dep['entryId']] = [
                    'tariff' => (string)($dep['tariffLabel'] ?? ''),
                    'priceCents' => (int)($dep['priceCents'] ?? 0),
                    'paidCents' => (int)($dep['paidCents'] ?? 0),
                    'settled' => !empty($dep['settled']),
                    'exempt' => !empty($dep['exempt']),
                    'unpriced' => !empty($dep['unpriced']),
                ];
            }
        }
        return ['url' => '../greffe/', 'entries' => $byEntry, 'configured' => !empty($bundle['config']['tariffs'])];
    } catch (Throwable $e) {
        return null; // the desk must never break Result'Anseo
    }
}

function ra_state(int $tid): array
{
    $t = (int)$tid;
    $tour = ra_tournament($tid);
    $numDist = max(1, min(RA_MAX_DIST, (int)$tour['ToNumDist']));
    $classes = ra_rows("SELECT ClId, ClDescription, ClSex, ClAgeFrom, ClAgeTo, ClValidClass, ClDivisionsAllowed FROM Classes WHERE ClTournament=$t AND ClAthlete=1 ORDER BY ClViewOrder, ClId");
    $divisions = ra_rows("SELECT DivId, DivDescription FROM Divisions WHERE DivTournament=$t AND DivAthlete=1 ORDER BY DivViewOrder, DivId");
    return [
        'tournament' => $tour,
        'numDist' => $numDist,
        'sessions' => ra_sessions($tid),
        'divisions' => array_map(fn($d) => ['id' => $d['DivId'], 'label' => $d['DivDescription']], $divisions),
        'classes' => array_map(fn($c) => [
            'id' => $c['ClId'], 'label' => $c['ClDescription'], 'sex' => (int)$c['ClSex'],
            'from' => (int)$c['ClAgeFrom'], 'to' => (int)$c['ClAgeTo'],
            'divisions' => $c['ClDivisionsAllowed'] === '' ? [] : explode(',', $c['ClDivisionsAllowed']),
        ], $classes),
        'faces' => ra_faces($tid),
        'distances' => ra_distances($tid, $numDist),
        'clubs' => array_map(fn($c) => ['id' => (int)$c['CoId'], 'code' => $c['CoCode'], 'name' => $c['CoNameComplete'] !== '' ? $c['CoNameComplete'] : $c['CoName']],
            ra_rows("SELECT CoId, CoCode, CoName, CoNameComplete FROM Countries WHERE CoTournament=$t ORDER BY CoCode")),
        'entries' => ra_entries($tid, $numDist),
        'staff' => ra_staff($tid),
        'staffTypes' => ra_staff_types(),
        'events' => ra_events_with_off($tid),
        'greffe' => ra_greffe($tid),
        'blocked' => ['entries' => IsBlocked(BIT_BLOCK_PARTICIPANT), 'scores' => IsBlocked(BIT_BLOCK_QUAL), 'competition' => IsBlocked(BIT_BLOCK_TOURDATA)],
        'levels' => ra_levels(),
    ];
}

function ra_tournaments(): array
{
    return array_map(fn($r) => ['id' => (int)$r['ToId'], 'code' => $r['ToCode'], 'name' => $r['ToName'], 'where' => $r['ToWhere'], 'from' => $r['ToWhenFrom'], 'to' => $r['ToWhenTo'], 'type' => $r['ToTypeName']],
        ra_rows("SELECT ToId, ToCode, ToName, ToWhere, ToWhenFrom, ToWhenTo, ToTypeName FROM Tournament ORDER BY ToWhenFrom DESC, ToId DESC LIMIT 300"));
}

// ── Licences (LookUpEntries, the FFTA base loaded by Ianseo) ─────────────────

function ra_lookup(int $tid, string $query): array
{
    $query = trim($query);
    if (mb_strlen($query) < 2) {
        return [];
    }
    $ioc = (string)(ra_tournament($tid)['ToIocCode'] ?? '');
    $like = StrSafe_DB('%' . $query . '%');
    $start = StrSafe_DB($query . '%');
    $where = "(LueCode LIKE $start OR LueFamilyName LIKE $like OR CONCAT(LueFamilyName, ' ', LueName) LIKE $like OR CONCAT(LueName, ' ', LueFamilyName) LIKE $like)";
    if ($ioc !== '') {
        $where .= ' AND LueIocCode=' . StrSafe_DB($ioc);
    }
    return array_map(fn($r) => [
        'code' => $r['LueCode'], 'name' => $r['LueFamilyName'], 'firstName' => $r['LueName'], 'sex' => (int)$r['LueSex'],
        'dob' => (string)$r['LueCtrlCode'] !== '0000-00-00' ? (string)$r['LueCtrlCode'] : '',
        'clubCode' => $r['LueCountry'], 'club' => $r['LueCoDescr'], 'division' => $r['LueDivision'], 'cls' => $r['LueClass'],
        'status' => (int)$r['LueStatus'],
    ], ra_rows("SELECT LueCode, LueFamilyName, LueName, LueSex, LueCtrlCode, LueCountry, LueCoDescr, LueDivision, LueClass, LueStatus
        FROM LookUpEntries WHERE $where ORDER BY LueDefault DESC, LueFamilyName, LueName, LueDivision LIMIT 40"));
}

// ── Engagements ───────────────────────────────────────────────────────────

function ra_target_no(int $session, int $target, string $letter): string
{
    return $target > 0 && $letter !== '' ? $session . str_pad((string)$target, 3, '0', STR_PAD_LEFT) . $letter : '';
}

function ra_set_target(int $enId, int $session, int $target, string $letter): void
{
    $letter = strtoupper(substr($letter, 0, 1));
    if ($target <= 0 || $letter === '') {
        $target = 0;
        $letter = '';
    }
    safe_w_sql("UPDATE Qualifications SET QuSession=" . (int)$session . ", QuTarget=" . (int)$target . ", QuLetter=" . StrSafe_DB($letter)
        . ", QuTargetNo=" . StrSafe_DB(ra_target_no($session, $target, $letter)) . ", QuBacknoPrinted=0 WHERE QuId=" . (int)$enId);
    safe_w_sql("UPDATE Entries SET EnMainInfoUpdate='" . date('Y-m-d H:i:s') . "' WHERE EnId=" . (int)$enId);
}

/**
 * Creates or updates one entry with Ianseo's own saveField(), field by field and in the same order
 * as Ianseo's participant grid, so that Ianseo's checks run (classes valid for the age and the
 * division, licence status from the FFTA base, team and ranking recalculation).
 */
function ra_save_entry(int $tid, array $in): array
{
    ra_require('entries', BIT_BLOCK_PARTICIPANT);
    global $JSON;
    $JSON = ['error' => 0];
    require_once 'Common/Fun_Various.inc.php';
    require_once 'Common/Lib/Fun_DateTime.inc.php';
    require_once 'Participants/lib.php';
    return ra_save_entry_fields($tid, $in);
}

function ra_save_entry_fields(int $tid, array $in): array
{

    $t = (int)$tid;
    $id = (int)($in['id'] ?? 0);
    $name = trim((string)($in['name'] ?? ''));
    $firstName = trim((string)($in['firstName'] ?? ''));
    $division = trim((string)($in['division'] ?? ''));
    $cls = trim((string)($in['cls'] ?? ''));
    $clubCode = mb_strtoupper(trim((string)($in['clubCode'] ?? '')));
    if ($name === '' || $firstName === '') {
        ra_fail('Le nom et le prénom sont obligatoires.');
    }
    if ($clubCode === '') {
        ra_fail('Le code du club est obligatoire.');
    }
    if (!ra_one("SELECT DivId FROM Divisions WHERE DivTournament=$t AND DivId=" . StrSafe_DB($division))) {
        ra_fail('Arme inconnue dans cette compétition.');
    }
    if (!ra_one("SELECT ClId FROM Classes WHERE ClTournament=$t AND ClId=" . StrSafe_DB($cls))) {
        ra_fail('Catégorie inconnue dans cette compétition.');
    }
    $session = (int)($in['session'] ?? 0);
    if ($session && !ra_one("SELECT SesOrder FROM Session WHERE SesTournament=$t AND SesType='Q' AND SesOrder=$session")) {
        ra_fail('Départ inconnu.');
    }
    $code = trim((string)($in['code'] ?? ''));
    if ($code !== '') {
        $dup = ra_one("SELECT e.EnId FROM Entries e INNER JOIN Qualifications q ON q.QuId=e.EnId WHERE e.EnTournament=$t AND e.EnCode=" . StrSafe_DB($code)
            . " AND q.QuSession=$session AND e.EnDivision=" . StrSafe_DB($division) . ($id ? " AND e.EnId<>$id" : ''));
        if ($dup) {
            ra_fail('Cet archer est déjà engagé dans ce départ avec cette arme.');
        }
    }

    // Target: "" = none, "12B" = target 12, place B; absent = keep the current one.
    $place = null;
    if (array_key_exists('targetNo', $in)) {
        $tn = strtoupper(trim((string)$in['targetNo']));
        if ($tn === '') {
            $place = [0, ''];
        } elseif (preg_match('/^0*(\d{1,3})\s*([A-Z])$/', $tn, $m)) {
            $place = [(int)$m[1], $m[2]];
            ra_check_slot($tid, $session, $place[0], $place[1], $id);
        } else {
            ra_fail('Cible invalide : tapez par exemple 12B.');
        }
    }

    $created = false;
    if (!$id) {
        $ioc = (string)(ra_tournament($tid)['ToIocCode'] ?? '');
        safe_w_sql("INSERT INTO Entries SET EnIocCode=" . StrSafe_DB($ioc) . ", EnTournament=$t");
        $id = (int)safe_w_last_id();
        safe_w_sql("INSERT INTO Qualifications SET QuId=$id");
        $created = true;
    } elseif (!ra_one("SELECT EnId FROM Entries WHERE EnId=$id AND EnTournament=$t")) {
        ra_fail('Engagement introuvable.');
    }

    // Ianseo reads through another connection than it writes, so no transaction: a new archer whose
    // save fails half-way is removed again.
    try {
        $fields = [
            'country_code' => $clubCode,
            'name' => $name,
            'firstname' => $firstName,
            'code' => $code,
            'dob' => (string)($in['dob'] ?? ''),
            'session' => $session,
            'sex' => (int)($in['sex'] ?? 0),
            'division' => $division,
            'ageclass' => $cls,
            'class' => $cls,
        ];
        foreach ($fields as $field => $value) {
            if ($field === 'dob' && $value === '') {
                continue;
            }
            saveField($field, $value, $id, $t);
        }
        // Club name: only when the club is new (Ianseo names it after its code) or when it was typed.
        $clubName = trim((string)($in['club'] ?? ''));
        $co = ra_one("SELECT c.CoId, c.CoName FROM Entries INNER JOIN Countries c ON c.CoId=EnCountry WHERE EnId=$id");
        if ($co && $clubName !== '' && ($co['CoName'] === $clubCode || !empty($in['renameClub']))) {
            safe_w_sql("UPDATE Countries SET CoName=" . StrSafe_DB(mb_substr($clubName, 0, 30)) . ", CoNameComplete=" . StrSafe_DB(mb_substr($clubName, 0, 80)) . " WHERE CoId=" . (int)$co['CoId']);
        }

        // Target face: the one chosen if allowed for this division and class, else Ianseo's default.
        $faces = ra_faces($tid)[$division . '|' . $cls] ?? [];
        $faceIds = array_column($faces, 'id');
        $face = (int)($in['face'] ?? 0);
        if (!in_array($face, $faceIds, true)) {
            $face = (int)($faceIds[0] ?? 0);
        }
        safe_w_sql("UPDATE Entries SET EnTimestamp=EnTimestamp, EnTargetFace=$face WHERE EnId=$id");

        // Target, in the départ chosen (checked before anything was written).
        if ($place === null) {
            $q = ra_one("SELECT QuTarget, QuLetter FROM Qualifications WHERE QuId=$id");
            $place = [(int)($q['QuTarget'] ?? 0), (string)($q['QuLetter'] ?? '')];
        }
        ra_set_target($id, $session, $place[0], $place[1]);
    } catch (Throwable $e) {
        if ($created) {
            deleteArcher($id);
        }
        throw $e;
    }

    $after = ra_one("SELECT EnClass, EnAgeClass FROM Entries WHERE EnId=$id") ?? [];
    $notice = '';
    if (($after['EnClass'] ?? '') !== $cls) {
        $notice = ($after['EnClass'] ?? '') === ''
            ? 'Ianseo n’a pas accepté la catégorie ' . $cls . ' (âge, sexe ou arme) : catégorie à corriger.'
            : 'Ianseo a placé l’archer en ' . $after['EnClass'] . ' (âge, sexe ou arme).';
    }
    return ['id' => $id, 'created' => $created, 'notice' => $notice];
}

function ra_check_slot(int $tid, int $session, int $target, string $letter, int $exceptId = 0): void
{
    $s = null;
    foreach (ra_sessions($tid) as $row) {
        if ($row['order'] === $session) {
            $s = $row;
        }
    }
    if (!$s) {
        ra_fail('Choisissez d’abord un départ.');
    }
    $last = $s['first'] + $s['targets'] - 1;
    $maxLetter = chr(64 + max(1, $s['perTarget']));
    if ($target < $s['first'] || $target > $last || $letter < 'A' || $letter > $maxLetter) {
        ra_fail("Cible hors du départ $session (cibles {$s['first']} à $last, lettres A à $maxLetter).");
    }
    $busy = ra_one("SELECT e.EnFirstName, e.EnName FROM Qualifications q INNER JOIN Entries e ON e.EnId=q.QuId
        WHERE e.EnTournament=" . (int)$tid . " AND q.QuSession=$session AND q.QuTarget=$target AND q.QuLetter=" . StrSafe_DB($letter) . ($exceptId ? " AND q.QuId<>$exceptId" : ''));
    if ($busy) {
        ra_fail("La place $target$letter est déjà prise par {$busy['EnFirstName']} {$busy['EnName']}.");
    }
}

function ra_delete_entry(int $tid, int $id): void
{
    ra_require('entries', BIT_BLOCK_PARTICIPANT);
    $row = ra_one("SELECT EnDivision, EnClass, QuScore FROM Entries INNER JOIN Qualifications ON QuId=EnId WHERE EnId=" . (int)$id . " AND EnTournament=" . (int)$tid);
    if (!$row) {
        ra_fail('Engagement introuvable.');
    }
    deleteArcher($id);
    if ((int)$row['QuScore'] > 0) {
        ra_recalc($tid, [[$row['EnDivision'] . $row['EnClass'], 0]], []);
    }
}

// ── Staff (Jury d'appel, arbitres, entraîneurs…) ───────────────────────────

function ra_staff_types(): array
{
    $fr = [1 => 'Arbitre', 2 => 'Directeur des tirs', 3 => 'Responsable organisation', 4 => 'Jury d’appel', 5 => 'Arbitre responsable',
        6 => 'Adjoint directeur des tirs', 7 => 'Président du jury d’appel', 8 => 'Jury d’appel suppléant', 9 => 'Responsable terrain',
        10 => 'Responsable résultats', 11 => 'Responsable logistique', 12 => 'Responsable presse', 13 => 'Délégué technique',
        14 => 'Président sportif', 15 => 'Speaker', 16 => 'Contrôle antidopage', 17 => 'Médecin', 18 => 'Directeur de compétition',
        19 => 'Vérificateur des résultats', 20 => 'Adjoint arbitre responsable', 21 => 'Arbitre de course', 22 => 'Observateur',
        23 => 'Classificateur en chef', 24 => 'Classificateur', 25 => 'Arbitre stagiaire'];
    $out = [];
    foreach (ra_rows('SELECT ItId, ItDescription, ItJudge, ItDoS, ItJury, ItOC FROM InvolvedType ORDER BY ItJury=0, ItJury, ItJudge=0, ItJudge, ItDoS=0, ItDoS, ItOC') as $r) {
        $out[] = ['id' => (int)$r['ItId'], 'label' => $fr[(int)$r['ItId']] ?? (string)$r['ItDescription']];
    }
    $out[] = ['id' => 0, 'label' => 'Entraîneur / autre']; // not an Ianseo type: kept as type 0
    return $out;
}

function ra_staff(int $tid): array
{
    return array_map(fn($r) => [
        'id' => (int)$r['TiId'], 'type' => (int)$r['TiType'], 'code' => $r['TiCode'], 'name' => $r['TiName'], 'firstName' => $r['TiGivenName'],
        'sex' => (int)$r['TiGender'], 'clubCode' => (string)($r['CoCode'] ?? ''), 'club' => (string)($r['CoName'] ?? ''),
    ], ra_rows("SELECT TiId, TiType, TiCode, TiName, TiGivenName, TiGender, CoCode, CoName FROM TournamentInvolved LEFT JOIN Countries ON CoId=TiCountry
        WHERE TiTournament=" . (int)$tid . " ORDER BY TiType, TiName, TiGivenName"));
}

function ra_country_id(int $tid, string $code, string $name = ''): int
{
    $code = mb_strtoupper(trim($code));
    if ($code === '') {
        return 0;
    }
    $row = ra_one("SELECT CoId FROM Countries WHERE CoTournament=" . (int)$tid . " AND CoCode=" . StrSafe_DB($code));
    if ($row) {
        return (int)$row['CoId'];
    }
    $name = trim($name) !== '' ? trim($name) : $code;
    safe_w_sql("INSERT INTO Countries SET CoTournament=" . (int)$tid . ", CoCode=" . StrSafe_DB($code) . ", CoName=" . StrSafe_DB(mb_substr($name, 0, 30)) . ", CoNameComplete=" . StrSafe_DB(mb_substr($name, 0, 80)));
    return (int)safe_w_last_id();
}

function ra_save_staff(int $tid, array $in): int
{
    ra_require('competition');
    require_once 'Common/Fun_FormatText.inc.php';
    $name = trim((string)($in['name'] ?? ''));
    if ($name === '') {
        ra_fail('Le nom est obligatoire.');
    }
    $id = (int)($in['id'] ?? 0);
    $set = 'TiType=' . (int)($in['type'] ?? 1)
        . ', TiCode=' . StrSafe_DB(mb_substr(trim((string)($in['code'] ?? '')), 0, 9))
        . ', TiName=' . StrSafe_DB(mb_substr(mb_strtoupper($name), 0, 64))
        . ', TiGivenName=' . StrSafe_DB(mb_substr(AdjustCaseTitle(trim((string)($in['firstName'] ?? ''))), 0, 64))
        . ', TiGender=' . ((int)($in['sex'] ?? 0) ? 1 : 0)
        . ', TiCountry=' . ra_country_id($tid, (string)($in['clubCode'] ?? ''), (string)($in['club'] ?? ''))
        . ", TiTimeStamp='" . date('Y-m-d H:i:s') . "'";
    if ($id) {
        safe_w_sql("UPDATE TournamentInvolved SET $set WHERE TiId=$id AND TiTournament=" . (int)$tid);
        return $id;
    }
    safe_w_sql("INSERT INTO TournamentInvolved SET TiTournament=" . (int)$tid . ", TiCodeLocal='', $set");
    return (int)safe_w_last_id();
}

function ra_delete_staff(int $tid, int $id): void
{
    ra_require('competition');
    safe_w_sql("DELETE FROM TournamentInvolved WHERE TiId=" . (int)$id . " AND TiTournament=" . (int)$tid);
}

// ── Concours ──────────────────────────────────────────────────────────────

function ra_save_tournament(int $tid, array $in): void
{
    ra_require('competition', BIT_BLOCK_TOURDATA);
    $name = trim((string)($in['name'] ?? ''));
    $from = (string)($in['from'] ?? '');
    $to = (string)($in['to'] ?? '');
    if ($name === '') {
        ra_fail('Le titre est obligatoire.');
    }
    $date = '/^\d{4}-\d{2}-\d{2}$/';
    if (!preg_match($date, $from) || !preg_match($date, $to) || $to < $from) {
        ra_fail('Dates invalides.');
    }
    safe_w_sql("UPDATE Tournament SET ToName=" . StrSafe_DB(mb_substr($name, 0, 150))
        . ", ToWhere=" . StrSafe_DB(mb_substr(trim((string)($in['where'] ?? '')), 0, 50))
        . ", ToWhenFrom=" . StrSafe_DB($from) . ", ToWhenTo=" . StrSafe_DB($to)
        . ", ToCommitee=" . StrSafe_DB(mb_substr(trim((string)($in['clubCode'] ?? '')), 0, 10))
        . ", ToComDescr=" . StrSafe_DB(mb_substr(trim((string)($in['club'] ?? '')), 0, 50))
        . " WHERE ToId=" . (int)$tid);
    // Keep Ianseo's open-competition header up to date. CreateTourSession() empties the whole PHP
    // session: put back what it removed (tokens of this and other modules), same competition.
    $kept = $_SESSION;
    CreateTourSession($tid);
    foreach ($kept as $k => $v) {
        if (!array_key_exists($k, $_SESSION)) {
            $_SESSION[$k] = $v;
        }
    }

    require_once 'Tournament/Fun_ManSessions.inc.php';
    foreach ((array)($in['sessions'] ?? []) as $s) {
        $order = (int)($s['order'] ?? 0);
        $row = ra_one("SELECT * FROM Session WHERE SesTournament=" . (int)$tid . " AND SesType='Q' AND SesOrder=$order");
        if (!$row) {
            continue;
        }
        $targets = max(1, min(999, (int)($s['targets'] ?? 1)));
        $per = max(1, min(26, (int)($s['perTarget'] ?? 4)));
        $first = max(1, min(999, (int)($s['first'] ?? 1)));
        $label = mb_substr(trim((string)($s['name'] ?? '')), 0, 50);
        if ($targets === (int)$row['SesTar4Session'] && $per === (int)$row['SesAth4Target'] && $first === (int)$row['SesFirstTarget'] && $label === $row['SesName']) {
            continue;
        }
        updateSession($tid, $order, 'Q', $label, null, $targets, $per, $first, 0, $row['SesDtStart'], $row['SesDtEnd'],
            $row['SesOdfCode'], $row['SesOdfPeriod'], $row['SesOdfVenue'], $row['SesOdfLocation'], $row['SesEvents']);
    }
}

// ── Targets ───────────────────────────────────────────────────────────────

/** Puts an entry on a place; the archer already there (if any) takes the moved archer's old place. */
function ra_place(int $tid, int $enId, int $session, int $target, string $letter): array
{
    ra_require('targets', BIT_BLOCK_PARTICIPANT);
    $t = (int)$tid;
    $me = ra_one("SELECT QuSession, QuTarget, QuLetter FROM Qualifications INNER JOIN Entries ON EnId=QuId WHERE QuId=" . (int)$enId . " AND EnTournament=$t");
    if (!$me) {
        ra_fail('Engagement introuvable.');
    }
    if ($target <= 0) {
        ra_set_target($enId, (int)$me['QuSession'], 0, '');
        return ['swapped' => 0];
    }
    $letter = strtoupper($letter);
    $other = ra_one("SELECT QuId FROM Qualifications INNER JOIN Entries ON EnId=QuId WHERE EnTournament=$t AND QuSession=" . (int)$session
        . " AND QuTarget=" . (int)$target . " AND QuLetter=" . StrSafe_DB($letter) . " AND QuId<>" . (int)$enId);
    $swapped = 0;
    if ($other) {
        $swapped = (int)$other['QuId'];
        // the other archer goes to my old place, but only inside his own départ
        if ((int)$me['QuSession'] === (int)$session && (int)$me['QuTarget'] > 0) {
            ra_set_target($swapped, $session, (int)$me['QuTarget'], (string)$me['QuLetter']);
        } else {
            ra_set_target($swapped, $session, 0, '');
        }
    }
    ra_check_slot($tid, $session, $target, $letter, $enId);
    ra_set_target($enId, $session, $target, $letter);
    return ['swapped' => $swapped];
}

/**
 * Generates the targets of one départ, as the old software did:
 *   mode "missing": keeps every placed archer and places the others,
 *   mode "all":     clears the départ and places everyone again.
 * Archers shooting the same distance on the same face share a target; on a target, clubs are mixed.
 */
function ra_generate(int $tid, int $session, string $mode, bool $confirmed): array
{
    ra_require('targets', BIT_BLOCK_PARTICIPANT);
    $t = (int)$tid;
    $ses = null;
    foreach (ra_sessions($tid) as $s) {
        if ($s['order'] === $session) {
            $ses = $s;
        }
    }
    if (!$ses) {
        ra_fail('Départ inconnu.');
    }
    $all = $mode === 'all';
    $scored = (int)(ra_one("SELECT COUNT(*) n FROM Qualifications INNER JOIN Entries ON EnId=QuId WHERE EnTournament=$t AND QuSession=$session AND QuScore>0")['n'] ?? 0);
    if ($all && $scored && !$confirmed) {
        return ['needsConfirm' => true, 'scored' => $scored];
    }
    $tour = ra_tournament($tid);
    $dist = ra_distances($tid, (int)$tour['ToNumDist']);
    $rows = ra_rows("SELECT e.EnId, e.EnDivision, e.EnClass, e.EnTargetFace, e.EnName, e.EnFirstName, c.CoCode, q.QuTarget, q.QuLetter
        FROM Entries e INNER JOIN Qualifications q ON q.QuId=e.EnId LEFT JOIN Countries c ON c.CoId=e.EnCountry
        WHERE e.EnTournament=$t AND e.EnAthlete=1 AND q.QuSession=$session ORDER BY e.EnDivision, e.EnClass, c.CoCode, e.EnName");

    $group = function (array $r) use ($dist): string {
        $d = $dist[$r['EnDivision'] . '|' . $r['EnClass']][0] ?? '';
        return $d . '#' . (int)$r['EnTargetFace'];
    };
    $per = max(1, $ses['perTarget']);
    $letters = range('A', chr(64 + $per));
    $occupied = [];   // target => [letter => group]
    $todo = [];
    foreach ($rows as $r) {
        if (!$all && (int)$r['QuTarget'] > 0 && $r['QuLetter'] !== '') {
            $occupied[(int)$r['QuTarget']][$r['QuLetter']] = $group($r);
        } else {
            $todo[] = $r;
        }
    }
    // By group (longest distance first), clubs interleaved so that a target mixes clubs.
    $groups = [];
    foreach ($todo as $r) {
        $groups[$group($r)][$r['CoCode'] ?? ''][] = $r;
    }
    uksort($groups, function ($a, $b) {
        $da = (int)preg_replace('/\D.*$/', '', $a);
        $db = (int)preg_replace('/\D.*$/', '', $b);
        return $db <=> $da ?: strcmp($a, $b);
    });
    $first = $ses['first'];
    $last = $ses['first'] + $ses['targets'] - 1;
    $placed = 0;
    $assign = [];
    $unplaced = [];
    $mixed = 0;
    foreach ($groups as $key => $byClub) {
        uasort($byClub, fn($x, $y) => count($y) <=> count($x));
        $queue = [];
        while ($byClub) {
            foreach ($byClub as $club => &$list) {
                $queue[] = array_shift($list);
                if (!$list) {
                    unset($byClub[$club]);
                }
            }
            unset($list);
        }
        foreach ($queue as $r) {
            $spot = null;
            // 1. a target of the same group with a free place  2. an empty target  3. any free place
            foreach ([1, 2, 3] as $pass) {
                for ($tg = $first; $tg <= $last && !$spot; $tg++) {
                    $used = $occupied[$tg] ?? [];
                    if (count($used) >= $per) {
                        continue;
                    }
                    $groupsHere = array_unique(array_values($used));
                    if ($pass === 1 && ($groupsHere !== [$key])) {
                        continue;
                    }
                    if ($pass === 2 && $used) {
                        continue;
                    }
                    foreach ($letters as $l) {
                        if (!isset($used[$l])) {
                            $spot = [$tg, $l, $pass];
                            break;
                        }
                    }
                }
                if ($spot) {
                    break;
                }
            }
            if (!$spot) {
                $unplaced[] = trim($r['EnFirstName'] . ' ' . $r['EnName']);
                continue;
            }
            [$tg, $l, $pass] = $spot;
            if ($pass === 3) {
                $mixed++;
            }
            $occupied[$tg][$l] = $key;
            $placed++;
            $assign[(int)$r['EnId']] = [$tg, $l];
        }
    }
    if ($all) {
        safe_w_sql("UPDATE Qualifications INNER JOIN Entries ON EnId=QuId SET QuTarget=0, QuLetter='', QuTargetNo='' WHERE EnTournament=$t AND QuSession=$session");
    }
    foreach ($assign as $enId => [$tg, $l]) {
        ra_set_target($enId, $session, $tg, $l);
    }
    return ['placed' => $placed, 'unplaced' => $unplaced, 'mixed' => $mixed, 'scored' => $scored];
}

// ── Scores ────────────────────────────────────────────────────────────────

/**
 * Saves the totals of one or more archers: per distance a score, a number of 10 and of 9
 * (ToGolds / ToXNine labels), checked like Ianseo's own score entry, then the rankings are
 * recalculated once, with Ianseo's own functions.
 * $rows: [{id, dist: [{s, g, x}, ...]}]
 */
function ra_save_scores(int $tid, array $rows): array
{
    ra_require('scores', BIT_BLOCK_QUAL);
    require_once 'Qualification/Fun_Qualification.local.inc.php';
    $t = (int)$tid;
    $tour = ra_tournament($tid);
    $numDist = max(1, min(RA_MAX_DIST, (int)$tour['ToNumDist']));
    $max = (int)$tour['ToMaxDistScore'];
    $events = [];
    $teams = [];
    $ids = [];
    $saved = 0;
    foreach ($rows as $row) {
        $id = (int)($row['id'] ?? 0);
        $e = ra_one("SELECT e.EnId, e.EnDivision, e.EnClass, e.EnCountry, e.EnFirstName, e.EnName, q.* FROM Entries e INNER JOIN Qualifications q ON q.QuId=e.EnId WHERE e.EnId=$id AND e.EnTournament=$t");
        if (!$e) {
            ra_fail('Engagement introuvable.');
        }
        $who = trim($e['EnFirstName'] . ' ' . $e['EnName']);
        $arrows = ra_arrows_per_distance($tid, (int)$e['QuSession']);
        $set = [];
        $changed = [];
        foreach (array_values((array)($row['dist'] ?? [])) as $i => $d) {
            $n = $i + 1;
            if ($n > $numDist) {
                break;
            }
            $s = max(0, (int)($d['s'] ?? 0));
            $g = max(0, (int)($d['g'] ?? 0));
            $x = max(0, (int)($d['x'] ?? 0));
            if ($max > 0 && $s > $max) {
                ra_fail("$who, distance $n : $s dépasse le maximum ($max).");
            }
            $maxArrows = $arrows[$n] ?? 0;
            if ($maxArrows > 0 && $g + $x > $maxArrows) {
                ra_fail("$who, distance $n : " . ($g + $x) . " flèches comptées en 10 et 9, pour $maxArrows tirées.");
            }
            if ($g * 10 + $x * 9 > $s && ($g || $x)) {
                ra_fail("$who, distance $n : $g × 10 et $x × 9 font plus que le score $s.");
            }
            if ($s !== (int)$e["QuD{$n}Score"] || $g !== (int)$e["QuD{$n}Gold"] || $x !== (int)$e["QuD{$n}Xnine"]) {
                $set[] = "QuD{$n}Score=$s, QuD{$n}Gold=$g, QuD{$n}Xnine=$x";
                $changed[] = $n;
            }
        }
        if (!$set) {
            continue;
        }
        $mask = 0;
        foreach ($changed as $n) {
            $mask |= (1 << $n);
        }
        safe_w_sql("UPDATE Qualifications SET " . implode(', ', $set) . ",
            QuConfirm=QuConfirm & (255-$mask), QuSigned=QuSigned & (255-$mask),
            QuScore=QuD1Score+QuD2Score+QuD3Score+QuD4Score+QuD5Score+QuD6Score+QuD7Score+QuD8Score,
            QuGold=QuD1Gold+QuD2Gold+QuD3Gold+QuD4Gold+QuD5Gold+QuD6Gold+QuD7Gold+QuD8Gold,
            QuXnine=QuD1Xnine+QuD2Xnine+QuD3Xnine+QuD4Xnine+QuD5Xnine+QuD6Xnine+QuD7Xnine+QuD8Xnine,
            QuHits=QuD1Hits+QuD2Hits+QuD3Hits+QuD4Hits+QuD5Hits+QuD6Hits+QuD7Hits+QuD8Hits,
            QuTimestamp='" . date('Y-m-d H:i:s') . "' WHERE QuId=$id");
        $ev = $e['EnDivision'] . $e['EnClass'];
        foreach ($changed as $n) {
            $events[$ev . '|' . $n] = [$ev, $n];
        }
        $events[$ev . '|0'] = [$ev, 0];
        $teams[$e['EnCountry'] . '|' . $ev] = [(int)$e['EnCountry'], $ev];
        $ids[] = $id;
        $saved++;
    }
    if ($saved) {
        ra_recalc($tid, array_values($events), array_values($teams), $ids);
    }
    return ['saved' => $saved];
}

function ra_arrows_per_distance(int $tid, int $session): array
{
    $out = [];
    foreach (ra_rows("SELECT DiDistance, DiEnds*DiArrows n FROM DistanceInformation WHERE DiTournament=" . (int)$tid . " AND DiSession=" . (int)$session . " AND DiType='Q'") as $r) {
        $out[(int)$r['DiDistance']] = (int)$r['n'];
    }
    return $out;
}

/** Same sequence as Qualification/UpdateQuals.php, run once for a batch. */
function ra_recalc(int $tid, array $events, array $teams, array $ids = []): void
{
    require_once 'Qualification/Fun_Qualification.local.inc.php';
    require_once 'Common/Lib/Obj_RankFactory.php';
    require_once 'Common/Fun_Sessions.inc.php';
    $t = (int)$tid;
    foreach ($events as [$ev, $dist]) {
        CalcQualRank((int)$dist, $ev);
    }
    $tour = ra_tournament($tid);
    if ((int)$tour['ToElabTeam'] !== 127) {
        foreach ($teams as [$country, $ev]) {
            MakeTeams($country, $ev);
        }
    }
    if (!$ids) {
        MakeIndAbs();
        MakeTeamsAbs();
        return;
    }
    $idList = implode(',', array_map('intval', $ids));
    $ind = array_column(ra_rows("SELECT DISTINCT IndEvent FROM Individuals WHERE IndTournament=$t AND IndId IN ($idList)"), 'IndEvent');
    if ($ind) {
        $dists = array_unique(array_map(fn($e) => (int)$e[1], $events));
        foreach ($dists as $d) {
            if ($d) {
                Obj_RankFactory::create('Abs', ['events' => $ind, 'dist' => $d])->calculate();
            }
        }
        $abs = Obj_RankFactory::create('Abs', ['events' => $ind, 'dist' => 0]);
        if ($abs->calculate()) {
            foreach ($abs->getEventsRankChanged() as $e) {
                ResetShootoff($e, 0, 0);
                for ($j = 1; $j <= 2; ++$j) {
                    ResetElimRows($e, $j);
                }
            }
        }
    }
    $team = array_column(ra_rows("SELECT DISTINCT TecEvent FROM TeamEligibleComponent WHERE TecTournament=$t AND TecId IN ($idList)"), 'TecEvent');
    if ($team) {
        $abs = Obj_RankFactory::create('AbsTeam', ['events' => $team]);
        if ($abs->calculate()) {
            foreach ($abs->getEventsRankChanged() as $e) {
                ResetShootoff($e, 1, 0);
            }
        }
    }
}

// ── Rankings ──────────────────────────────────────────────────────────────

/** Ianseo's individual events (Events, EvTeamEvent=0) in Ianseo's order, with how many archers are in each. */
function ra_events(int $tid): array
{
    $t = (int)$tid;
    return array_map(fn($r) => ['code' => $r['EvCode'], 'name' => $r['EvEventName'], 'count' => (int)$r['n']],
        ra_rows("SELECT EvCode, EvEventName, EvProgr, COUNT(IndId) n FROM Events
            LEFT JOIN Individuals ON IndTournament=EvTournament AND IndEvent=EvCode
            WHERE EvTournament=$t AND EvTeamEvent=0 GROUP BY EvCode, EvEventName, EvProgr ORDER BY EvProgr, EvCode"));
}

/** ra_events() plus, per event, how many shoots outside the event it would hold (offCount). */
function ra_events_with_off(int $tid): array
{
    $offCount = [];
    foreach (ra_offevent_members($tid) as $codes) {
        foreach ($codes as $c) {
            $offCount[$c] = ($offCount[$c] ?? 0) + 1;
        }
    }
    return array_map(fn($ev) => $ev + ['offCount' => $offCount[$ev['code']] ?? 0], ra_events($tid));
}

/** [entryId => [eventCode => Ianseo's rank in that event]] from Individuals (kept by Ianseo from EventClass). */
function ra_event_members(int $tid): array
{
    $out = [];
    foreach (ra_rows("SELECT IndId, IndEvent, IndRank FROM Individuals WHERE IndTournament=" . (int)$tid) as $r) {
        $out[(int)$r['IndId']][$r['IndEvent']] = (int)$r['IndRank'];
    }
    return $out;
}

/**
 * Shoots outside the events: entries that Ianseo's own rule (Qualification/Fun_Qualification
 * MakeIndividuals: EventClass on division, class, sub-class and add-ons) puts in an event, but that
 * are not in it — participation to the individual events set to "no" (EnIndFEvent=0), or a licence
 * status that Ianseo excludes. [entryId => [eventCode, ...]]
 */
function ra_offevent_members(int $tid): array
{
    $t = (int)$tid;
    $out = [];
    foreach (ra_rows("SELECT DISTINCT EnId, EcCode
        FROM Entries
        LEFT JOIN ExtraData ON EnId=EdId AND EdType='P'
        INNER JOIN EventClass ON EnTournament=EcTournament AND EcTeamEvent=0 AND EnDivision=EcDivision AND EnClass=EcClass
            AND IF(EcSubClass='', TRUE, EcSubClass=EnSubClass) AND (IFNULL(EdExtra,0) & EcExtraAddons) = EcExtraAddons
        LEFT JOIN Individuals ON IndId=EnId AND IndTournament=EnTournament AND IndEvent=EcCode
        WHERE EnTournament=$t AND EnAthlete=1 AND IndEvent IS NULL") as $r) {
        $out[(int)$r['EnId']][] = $r['EcCode'];
    }
    return $out;
}

/**
 * Rankings by Ianseo event (Events / Individuals: an event may group several classes, e.g.
 * "U13-U15 Femme Arc à Poulies"), optionally limited to some départs, to the clubs of one region or
 * department (FFTA club code: 2 digits of region, then 2 of department), to some events and to the
 * first N.
 * Whole event (general, all départs): Ianseo's own rank (IndRank, which knows the tie-breaks and
 * shoot-offs). Any filter: ranks recomputed inside the selection (score, then 10, then 9; equal on
 * all three = same rank).
 */
function ra_ranking(int $tid, array $opt): array
{
    $state = ra_state($tid);
    $scope = (string)($opt['scope'] ?? 'general');
    $code = preg_replace('/\D/', '', (string)($opt['code'] ?? ''));
    $prefixLen = $scope === 'regional' ? 2 : ($scope === 'departmental' ? 4 : 0);
    $prefix = $prefixLen ? substr($code, 0, $prefixLen) : '';
    if ($prefixLen && strlen($prefix) < $prefixLen) {
        ra_fail($scope === 'regional' ? 'Indiquez le n° de région (2 chiffres du code club).' : 'Indiquez le n° de département (4 premiers chiffres du code club : région puis département).');
    }
    $sessions = array_map('intval', (array)($opt['sessions'] ?? []));
    $wanted = array_map('strval', (array)($opt['categories'] ?? []));
    $top = max(0, (int)($opt['top'] ?? 0));
    $withZero = !empty($opt['withZero']);
    $ianseoRanks = $prefix === '' && !$sessions;
    $withOff = !array_key_exists('offEvent', $opt) || !empty($opt['offEvent']); // on by default

    $members = ra_event_members($tid);
    $off = ra_offevent_members($tid);
    $offByEvent = [];
    $events = $state['events'];
    $byEvent = [];
    foreach ($state['entries'] as $e) {
        if ($sessions && !in_array($e['session'], $sessions, true)) {
            continue;
        }
        if ($prefix !== '' && strpos(preg_replace('/\D/', '', $e['clubCode']), $prefix) !== 0) {
            continue;
        }
        if (!$withZero && $e['score'] <= 0) {
            continue;
        }
        foreach ($members[$e['id']] ?? [] as $ev => $rank) {
            if ($wanted && !in_array($ev, $wanted, true)) {
                continue;
            }
            $e['eventRank'] = $rank;
            $byEvent[$ev][] = $e;
        }
        if ($withOff) {
            foreach ($off[$e['id']] ?? [] as $ev) {
                if ($wanted && !in_array($ev, $wanted, true)) {
                    continue;
                }
                $e['eventRank'] = 0;
                $offByEvent[$ev][] = $e;
            }
        }
    }
    $out = [];
    // Events first, then — at the end of the listing — the shoots outside the events, under the
    // name of the event they would belong to, ranked among themselves.
    $sections = [];
    foreach ($events as $ev) {
        $sections[] = [$ev, $byEvent[$ev['code']] ?? [], false];
    }
    foreach ($events as $ev) {
        $sections[] = [$ev, $offByEvent[$ev['code']] ?? [], true];
    }
    foreach ($sections as [$ev, $rows, $isOff]) {
        if (!$rows) {
            continue;
        }
        usort($rows, fn($a, $b) => [$b['score'], $b['gold'], $b['xnine'], $a['name'], $a['firstName']] <=> [$a['score'], $a['gold'], $a['xnine'], $b['name'], $b['firstName']]);
        $list = [];
        $prev = null;
        $rank = 0;
        foreach ($rows as $i => $e) {
            $sig = [$e['score'], $e['gold'], $e['xnine']];
            if ($sig !== $prev) {
                $rank = $i + 1;
                $prev = $sig;
            }
            $shown = $e['score'] <= 0 ? 0 : (!$isOff && $ianseoRanks && $e['eventRank'] > 0 ? $e['eventRank'] : $rank);
            if ($top && $shown > $top) {
                continue;
            }
            $list[] = [
                'rank' => $shown, 'id' => $e['id'], 'code' => $e['code'],
                'name' => $e['name'], 'firstName' => $e['firstName'], 'clubCode' => $e['clubCode'], 'club' => $e['club'],
                'category' => $e['division'] . ' ' . $e['cls'],
                'session' => $e['session'], 'target' => $e['target'] ? $e['target'] . $e['letter'] : '',
                'dist' => array_map(fn($d) => $d['s'], $e['dist']), 'score' => $e['score'], 'gold' => $e['gold'], 'xnine' => $e['xnine'],
            ];
        }
        if ($ianseoRanks && !$isOff) {
            usort($list, fn($a, $b) => [$a['rank'] ?: PHP_INT_MAX, $a['name']] <=> [$b['rank'] ?: PHP_INT_MAX, $b['name']]);
        }
        $out[] = ['category' => $ev['code'], 'label' => $ev['name'], 'offEvent' => $isOff, 'count' => count($rows), 'rows' => $list];
    }
    $title = ['general' => 'Classement général', 'regional' => 'Classement régional', 'departmental' => 'Classement départemental'][$scope] ?? 'Classement';
    if ($prefix !== '') {
        $title .= ' (clubs ' . $prefix . '…)';
    }
    $missing = count(array_filter($state['entries'], fn($e) => empty($members[$e['id']]) && empty($off[$e['id']])));
    return ['title' => $title, 'tournament' => $state['tournament'], 'numDist' => $state['numDist'], 'distances' => $state['distances'],
        'groups' => $out, 'withoutEvent' => $missing];
}

/** Archers of a same Ianseo event level on score, 10 and 9 (score > 0). */
function ra_ties(int $tid): array
{
    $state = ra_state($tid);
    $members = ra_event_members($tid);
    $names = array_column($state['events'], 'name', 'code');
    $order = array_flip(array_column($state['events'], 'code'));
    $by = [];
    foreach ($state['entries'] as $e) {
        if ($e['score'] <= 0) {
            continue;
        }
        foreach ($members[$e['id']] ?? [] as $ev => $rank) {
            $e['eventRank'] = $rank;
            $by[$ev . '|' . $e['score'] . '|' . $e['gold'] . '|' . $e['xnine']][] = $e;
        }
    }
    $out = [];
    foreach ($by as $key => $list) {
        if (count($list) < 2) {
            continue;
        }
        $e = $list[0];
        $ev = explode('|', $key)[0];
        $out[] = [
            'category' => $ev,
            'label' => $names[$ev] ?? $ev,
            'score' => $e['score'], 'gold' => $e['gold'], 'xnine' => $e['xnine'],
            'rank' => min(array_map(fn($x) => $x['eventRank'] ?: 9999, $list)),
            'archers' => array_map(fn($x) => ['id' => $x['id'], 'name' => $x['name'], 'firstName' => $x['firstName'], 'club' => $x['club'], 'category' => $x['division'] . ' ' . $x['cls'], 'session' => $x['session'], 'target' => $x['target'] ? $x['target'] . $x['letter'] : '', 'rank' => $x['eventRank']], $list),
        ];
    }
    usort($out, fn($a, $b) => [$order[$a['category']] ?? 999, $a['rank']] <=> [$order[$b['category']] ?? 999, $b['rank']]);
    return $out;
}
