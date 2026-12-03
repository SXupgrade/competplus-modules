<?php
/**
 * Synchro Compet+ — inscriptions.competplus.fr ↔ Ianseo.
 *
 * Import (inscriptions → Ianseo), same rules as Compet+ (core/services/inscriptions-import.mapper.js):
 *   - only accepted entries; a licence is required;
 *   - class = "<category><F|H>" among the competition's classes, else the first class starting
 *     with the category; division must exist in the competition;
 *   - départs matched by order (1st inscriptions session → Ianseo départ 1, …);
 *   - épreuve flags (qualification, duels) when the entry names an épreuve;
 *   - identity from Ianseo's licence base (LookUpEntries) first, else from the entry.
 * On competition day Ianseo is the reference: new archers are added, a change to an archer already
 * in Ianseo waits for a tick in the module, a cancellation is only reported, nothing is deleted.
 *
 * Back to inscriptions: targets (POST /sync/targets) and the Greffe's payments (POST /sync/payments);
 * online payments are also brought into the Greffe's cash desk when the Greffe module is installed.
 */

require_once __DIR__ . '/core.php';

function cs_fetch_competition(int $tid): array
{
    $data = cs_insc('GET', '/api/v1/registrations/sync/competition', cs_token('inscriptions', $tid));
    $data = $data['data'] ?? $data;
    if (!is_array($data['competition'] ?? null)) {
        throw new RuntimeException('Réponse inattendue d’inscriptions.competplus.fr (compétition absente).');
    }
    return $data;
}

/** Short description of a competition, to check a token. */
function cs_describe_competition(array $data): string
{
    $c = $data['competition'];
    $counts = $data['entries']['countsByStatus'] ?? [];
    return sprintf('« %s », %s, %d départ(s), %d inscrit(s) dont %d accepté(s)', (string)($c['name'] ?? '?'),
        trim(($c['locationCity'] ?? '') . ' ' . ($c['eventDate'] ?? '')), count($c['sessions'] ?? []),
        (int)($data['entries']['total'] ?? 0), (int)($counts['accepted'] ?? 0));
}

// ── Ianseo side ───────────────────────────────────────────────────────────

function cs_ianseo_context(int $tid): array
{
    $t = (int)$tid;
    return [
        'classes' => cs_rows("SELECT ClId, ClSex FROM Classes WHERE ClTournament=$t AND ClAthlete=1 ORDER BY ClViewOrder, ClId"),
        'divisions' => array_column(cs_rows("SELECT DivId FROM Divisions WHERE DivTournament=$t AND DivAthlete=1"), 'DivId'),
        'sessions' => cs_rows("SELECT SesOrder, SesName, SesTar4Session, SesAth4Target, SesFirstTarget FROM Session WHERE SesTournament=$t AND SesType='Q' ORDER BY SesOrder"),
        'entries' => cs_rows("SELECT e.EnId, e.EnCode, e.EnName, e.EnFirstName, e.EnDivision, e.EnClass, e.EnSex, q.QuSession, q.QuTarget, q.QuLetter
            FROM Entries e INNER JOIN Qualifications q ON q.QuId=e.EnId WHERE e.EnTournament=$t AND e.EnAthlete=1"),
    ];
}

function cs_sex_letter(string $gender): string
{
    $g = strtoupper(trim($gender));
    return in_array($g, ['F', 'D'], true) ? 'F' : (in_array($g, ['H', 'M'], true) ? 'H' : '');
}

function cs_resolve_class(array $classes, string $category, string $gender): string
{
    $cat = trim($category);
    if ($cat === '') {
        return '';
    }
    $ids = array_column($classes, 'ClId');
    $sex = cs_sex_letter($gender);
    if ($sex !== '' && in_array($cat . $sex, $ids, true)) {
        return $cat . $sex;
    }
    foreach ($ids as $id) {
        if (strpos($id, $cat) === 0) {
            return $id;
        }
    }
    return '';
}

/** "01A", "1A", "1-01A" → [target, letter]; null if no usable target. */
function cs_parse_target(?string $value): ?array
{
    $v = strtoupper(trim((string)$value));
    if (preg_match('/(\d{1,3})\s*([A-Z])$/', $v, $m)) {
        return [(int)$m[1], $m[2]];
    }
    return null;
}

function cs_target_label(int $target, string $letter): ?string
{
    return $target > 0 && $letter !== '' ? str_pad((string)$target, 2, '0', STR_PAD_LEFT) . $letter : null;
}

function cs_norm_name(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['’' => "'", '‘' => "'", '`' => "'"]);
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if ($t !== false && $t !== '') {
            $s = $t;
        }
    }
    return preg_replace('/[^a-z0-9]+/', ' ', $s);
}

// ── Import plan ───────────────────────────────────────────────────────────

/**
 * What the import would do, without writing anything.
 *   sessions: inscriptions départs missing in Ianseo (created on apply)
 *   create:   new archers;  change: archer already in Ianseo with a difference (to confirm)
 *   cancelled: archer in Ianseo whose entry is cancelled/refused on inscriptions (report only)
 *   skipped:  entries that cannot be imported, with the reason;  same: count of unchanged
 */
function cs_import_plan(int $tid, ?array $data = null): array
{
    $data = $data ?? cs_fetch_competition($tid);
    $ctx = cs_ianseo_context($tid);
    $links = cs_links($tid);
    $byInsc = array_flip(array_map('strval', $links)); // insc id → EnId
    $comp = $data['competition'];
    $inscSessions = $comp['sessions'] ?? [];
    usort($inscSessions, fn($a, $b) => (int)($a['sortOrder'] ?? 0) <=> (int)($b['sortOrder'] ?? 0));
    $sessionOrder = [];
    foreach ($inscSessions as $i => $s) {
        $sessionOrder[(string)$s['id']] = $i + 1;
    }
    $ianseoSessions = array_column($ctx['sessions'], null, 'SesOrder');
    $missingSessions = [];
    foreach ($inscSessions as $i => $s) {
        if (!isset($ianseoSessions[$i + 1])) {
            $missingSessions[] = ['order' => $i + 1, 'name' => (string)($s['name'] ?? ''), 'targets' => (int)($s['targetCount'] ?? 0), 'perTarget' => (int)($s['archersPerTarget'] ?? 0)];
        }
    }
    $epreuves = [];
    foreach ($comp['epreuves'] ?? [] as $ep) {
        $epreuves[(string)($ep['code'] ?? '')] = $ep;
    }
    $existingById = array_column($ctx['entries'], null, 'EnId');
    $byCodeSession = [];
    foreach ($ctx['entries'] as $e) {
        $byCodeSession[strtoupper($e['EnCode']) . '|' . $e['QuSession']][] = $e;
    }
    // One licence on each side (one entry online, one in Ianseo) = the same archer, whatever the départ.
    $inscPerLicence = [];
    foreach ($data['entries']['items'] ?? [] as $en) {
        $l = strtoupper(trim((string)($en['fftaLicence'] ?? '')));
        if ($l !== '' && ($en['status'] ?? '') !== 'refused') {
            $inscPerLicence[$l] = ($inscPerLicence[$l] ?? 0) + 1;
        }
    }
    $ianseoPerLicence = [];
    foreach ($ctx['entries'] as $e) {
        $ianseoPerLicence[strtoupper($e['EnCode'])][] = $e;
    }
    $plan = ['sessions' => $missingSessions, 'create' => [], 'change' => [], 'cancelled' => [], 'skipped' => [], 'same' => 0, 'pendingOnline' => 0];
    foreach ($data['entries']['items'] ?? [] as $en) {
        $status = (string)($en['status'] ?? '');
        $licence = strtoupper(trim((string)($en['fftaLicence'] ?? '')));
        $who = trim(($en['archerFirstname'] ?? '') . ' ' . ($en['archerLastname'] ?? '')) ?: (string)($en['archerName'] ?? '?');
        $session = $sessionOrder[(string)($en['sessionId'] ?? '')] ?? 1;
        $linked = $byInsc[(string)$en['id']] ?? null;
        $existing = $linked && isset($existingById[$linked]) ? $existingById[$linked] : null;
        if (!$existing && $licence !== '') {
            foreach ($byCodeSession[$licence . '|' . $session] ?? [] as $cand) {
                if ($cand['EnDivision'] === (string)($en['division'] ?? '') || count($byCodeSession[$licence . '|' . $session]) === 1) {
                    $existing = $cand;
                    break;
                }
            }
        }
        if (!$existing && $licence !== '' && ($inscPerLicence[$licence] ?? 0) === 1 && count($ianseoPerLicence[$licence] ?? []) === 1) {
            $existing = $ianseoPerLicence[$licence][0];
        }
        if ($status !== 'accepted') {
            if (in_array($status, ['pending', 'waitlist', 'quota'], true)) {
                $plan['pendingOnline']++;
            } elseif ($existing) {
                $plan['cancelled'][] = ['inscId' => $en['id'], 'enId' => (int)$existing['EnId'], 'who' => $who, 'licence' => $licence, 'status' => $status];
            }
            continue;
        }
        if ($licence === '') {
            $plan['skipped'][] = ['who' => $who, 'reason' => 'Pas de numéro de licence'];
            continue;
        }
        $ep = null;
        $epCode = (string)($en['epreuveCode'] ?? '');
        if ($epCode !== '' && $epreuves) {
            $ep = $epreuves[$epCode] ?? null;
            if (!$ep) {
                $plan['skipped'][] = ['who' => $who, 'licence' => $licence, 'reason' => "Épreuve « $epCode » inconnue de la compétition"];
                continue;
            }
        }
        $cls = cs_resolve_class($ctx['classes'], (string)($en['category'] ?? ''), (string)($en['gender'] ?? ''));
        if ($cls === '') {
            $plan['skipped'][] = ['who' => $who, 'licence' => $licence, 'reason' => 'Catégorie ' . ($en['category'] ?? '?') . ' ' . ($en['gender'] ?? '') . ' sans classe Ianseo'];
            continue;
        }
        $div = trim((string)($en['division'] ?? ''));
        if (!in_array($div, $ctx['divisions'], true)) {
            $plan['skipped'][] = ['who' => $who, 'licence' => $licence, 'reason' => "Arme « $div » absente de la compétition Ianseo"];
            continue;
        }
        $row = [
            'inscId' => (string)$en['id'], 'licence' => $licence, 'who' => $who,
            'familyName' => trim((string)($en['archerLastname'] ?? '')), 'givenName' => trim((string)($en['archerFirstname'] ?? '')),
            'sex' => cs_sex_letter((string)($en['gender'] ?? '')) === 'F' ? 1 : 0, 'club' => trim((string)($en['archerClub'] ?? '')),
            'division' => $div, 'cls' => $cls, 'session' => $session,
            'target' => !empty($en['seatPublishedAt']) && !empty($en['chosenSeat']) ? (string)$en['chosenSeat'] : (string)($en['targetNumber'] ?? ''),
            'flags' => $ep ? ['indQual' => !empty($ep['hasQualification']) ? 1 : 0, 'indFin' => !empty($ep['hasIndividualDuels']) ? 1 : 0, 'teamFin' => !empty($ep['hasTeamDuels']) ? 1 : 0, 'mixFin' => !empty($ep['hasMixedDoubleDuels']) ? 1 : 0] : null,
            'optOut' => !empty($en['resultsPublicationOptOut']),
        ];
        if (!$existing) {
            $plan['create'][] = $row;
            continue;
        }
        $diff = [];
        if ($existing['EnDivision'] !== $div) {
            $diff[] = ['field' => 'Arme', 'from' => $existing['EnDivision'], 'to' => $div];
        }
        if ($existing['EnClass'] !== $cls) {
            $diff[] = ['field' => 'Catégorie', 'from' => $existing['EnClass'] ?: '—', 'to' => $cls];
        }
        if ((int)$existing['QuSession'] !== $session) {
            $diff[] = ['field' => 'Départ', 'from' => (string)$existing['QuSession'], 'to' => (string)$session];
        }
        $row['enId'] = (int)$existing['EnId'];
        $row['hasTarget'] = (int)$existing['QuTarget'] > 0 ? cs_target_label((int)$existing['QuTarget'], (string)$existing['QuLetter']) : null;
        if ($diff) {
            $row['diff'] = $diff;
            $plan['change'][] = $row;
        } else {
            $plan['same']++;
            if (!$linked) {
                $plan['link'][] = ['enId' => (int)$existing['EnId'], 'inscId' => $row['inscId']];
            }
        }
    }
    $plan['competition'] = ['name' => (string)($comp['name'] ?? ''), 'sessions' => count($inscSessions)];
    $plan['fetchedAt'] = gmdate('c');
    return $plan;
}

// ── Import apply ──────────────────────────────────────────────────────────

/**
 * Applies a plan: missing départs, new archers, and the changes listed in $changeIds (inscriptions
 * entry ids the organiser ticked). Returns counts and notices.
 */
function cs_import_apply(int $tid, array $plan, array $changeIds = []): array
{
    if ((int)checkFullACL(AclParticipants, 'pEntries', AclReadOnly, false) < AclReadWrite && PHP_SAPI !== 'cli' && empty($GLOBALS['CS_CRON'])) {
        throw new RuntimeException('Votre compte Ianseo n’a pas le droit de modifier les participants.', 403);
    }
    if (IsBlocked(BIT_BLOCK_PARTICIPANT)) {
        throw new RuntimeException('Les participants sont verrouillés dans Ianseo (Compétition › Sécurité).', 423);
    }
    global $JSON;
    $JSON = ['error' => 0];
    require_once 'Common/Fun_Various.inc.php';
    require_once 'Common/Lib/Fun_DateTime.inc.php';
    require_once 'Participants/lib.php';
    $out = ['sessions' => 0, 'created' => 0, 'changed' => 0, 'linked' => 0, 'notices' => []];
    if ($plan['sessions']) {
        require_once 'Tournament/Fun_ManSessions.inc.php';
        foreach ($plan['sessions'] as $s) {
            insertSession($tid, $s['order'], 'Q', mb_substr($s['name'], 0, 50), null, max(1, $s['targets'] ?: 10), max(1, $s['perTarget'] ?: 4), 1, 0);
            // Same distances and ends as départ 1.
            safe_w_sql('INSERT IGNORE INTO DistanceInformation (DiTournament, DiSession, DiDistance, DiEnds, DiArrows, DiType, DiTourRules)
                SELECT DiTournament, ' . (int)$s['order'] . ', DiDistance, DiEnds, DiArrows, DiType, DiTourRules FROM DistanceInformation WHERE DiTournament=' . (int)$tid . " AND DiSession=1 AND DiType='Q'");
            $out['sessions']++;
        }
    }
    $links = cs_links($tid);
    foreach ($plan['link'] ?? [] as $l) {
        $links[(string)$l['enId']] = $l['inscId'];
        $out['linked']++;
    }
    foreach ($plan['create'] as $row) {
        try {
            $enId = cs_write_entry($tid, $row, null);
            $links[(string)$enId] = $row['inscId'];
            $out['created']++;
        } catch (Throwable $e) {
            $out['notices'][] = $row['who'] . ' : ' . $e->getMessage();
        }
    }
    $want = array_flip(array_map('strval', $changeIds));
    foreach ($plan['change'] as $row) {
        if (!isset($want[$row['inscId']])) {
            continue;
        }
        try {
            cs_write_entry($tid, $row, (int)$row['enId']);
            $links[(string)$row['enId']] = $row['inscId'];
            $out['changed']++;
        } catch (Throwable $e) {
            $out['notices'][] = $row['who'] . ' : ' . $e->getMessage();
        }
    }
    cs_json_set('links', $tid, $links);
    return $out;
}

/**
 * Writes one archer with Ianseo's own saveField(), in the order of Ianseo's participant grid
 * (Ianseo's class checks, licence status, rankings recalculation). Returns the EnId.
 */
function cs_write_entry(int $tid, array $row, ?int $enId): int
{
    $t = (int)$tid;
    $lue = cs_one('SELECT LueFamilyName, LueName, LueSex, LueCtrlCode, LueCountry, LueCoDescr FROM LookUpEntries WHERE LueCode=' . StrSafe_DB($row['licence'])
        . ' ORDER BY LueDefault DESC LIMIT 1');
    $created = false;
    if (!$enId) {
        $ioc = (string)(cs_tournament($tid)['ToIocCode'] ?? '');
        safe_w_sql('INSERT INTO Entries SET EnIocCode=' . StrSafe_DB($ioc) . ", EnTournament=$t");
        $enId = (int)safe_w_last_id();
        safe_w_sql("INSERT INTO Qualifications SET QuId=$enId");
        $created = true;
    }
    $sessionBefore = (int)(cs_one("SELECT QuSession FROM Qualifications WHERE QuId=$enId")['QuSession'] ?? 0);
    try {
        $clubCode = $lue ? (string)$lue['LueCountry'] : '';
        $clubName = $lue ? (string)$lue['LueCoDescr'] : $row['club'];
        if ($clubCode === '' && $row['club'] !== '') {
            // No licence base: a club of the same name already in the competition (case, accents
            // and apostrophes ignored).
            $want = cs_norm_name($row['club']);
            foreach (cs_rows("SELECT CoCode, CoName, CoNameComplete FROM Countries WHERE CoTournament=$t") as $co) {
                if (cs_norm_name($co['CoNameComplete']) === $want || cs_norm_name($co['CoName']) === $want) {
                    $clubCode = (string)$co['CoCode'];
                    break;
                }
            }
        }
        $fields = [];
        if ($clubCode !== '') {
            $fields['country_code'] = $clubCode;
        }
        if ($created) {
            $fields['name'] = $lue ? (string)$lue['LueFamilyName'] : $row['familyName'];
            $fields['firstname'] = $lue ? (string)$lue['LueName'] : $row['givenName'];
            $fields['code'] = $row['licence'];
            if ($lue && (string)$lue['LueCtrlCode'] !== '' && (string)$lue['LueCtrlCode'] !== '0000-00-00') {
                $fields['dob'] = (string)$lue['LueCtrlCode'];
            }
        }
        $fields['session'] = (int)$row['session'];
        $fields['sex'] = $lue ? (int)$lue['LueSex'] : (int)$row['sex'];
        $fields['division'] = $row['division'];
        $fields['ageclass'] = $row['cls'];
        $fields['class'] = $row['cls'];
        foreach ($fields as $field => $value) {
            saveField($field, $value, $enId, $t);
        }
        if ($clubCode !== '' && $clubName !== '') {
            safe_w_sql('UPDATE Countries SET CoNameComplete=' . StrSafe_DB(mb_substr($clubName, 0, 80)) . ", CoName=IF(CoName=CoCode, " . StrSafe_DB(mb_substr($clubName, 0, 30)) . ", CoName)
                WHERE CoTournament=$t AND CoCode=" . StrSafe_DB($clubCode) . " AND (CoNameComplete='' OR CoName=CoCode)");
        }
        if (is_array($row['flags'] ?? null)) {
            $f = $row['flags'];
            safe_w_sql('UPDATE Entries SET EnIndClEvent=' . (int)$f['indQual'] . ', EnIndFEvent=' . (int)$f['indFin'] . ', EnTeamFEvent=' . (int)$f['teamFin'] . ', EnTeamMixEvent=' . (int)$f['mixFin'] . " WHERE EnId=$enId");
        }
        // Target face: Ianseo's default for the division and class (same rule as its participant grid).
        $face = cs_one("SELECT TfId FROM TargetFaces WHERE TfTournament=$t AND IF(TfRegExp>'', " . StrSafe_DB($row['division'] . $row['cls']) . ' REGEXP TfRegExp, ' . StrSafe_DB($row['division'] . $row['cls']) . " LIKE TfClasses) ORDER BY TfDefault DESC, TfRegExp>'' DESC LIMIT 1");
        safe_w_sql('UPDATE Entries SET EnTimestamp=EnTimestamp, EnTargetFace=' . (int)($face['TfId'] ?? 0) . " WHERE EnId=$enId");
        // Target chosen online, for a new archer only, when that place is free in Ianseo.
        $target = $created ? cs_parse_target($row['target'] ?? '') : null;
        if ($target) {
            $busy = cs_one("SELECT q.QuId FROM Qualifications q INNER JOIN Entries e ON e.EnId=q.QuId WHERE e.EnTournament=$t AND q.QuSession=" . (int)$row['session'] . ' AND q.QuTarget=' . $target[0] . ' AND q.QuLetter=' . StrSafe_DB($target[1]));
            if (!$busy) {
                safe_w_sql('UPDATE Qualifications SET QuTarget=' . $target[0] . ', QuLetter=' . StrSafe_DB($target[1]) . ', QuTargetNo=' . StrSafe_DB($row['session'] . str_pad((string)$target[0], 3, '0', STR_PAD_LEFT) . $target[1]) . " WHERE QuId=$enId");
            }
        } elseif (!$created && $sessionBefore !== (int)$row['session']) {
            // Départ changed: the old target belongs to the old départ, the archer is placed again.
            safe_w_sql("UPDATE Qualifications SET QuTarget=0, QuLetter='', QuTargetNo='' WHERE QuId=$enId");
        }
        if (!empty($row['optOut'])) {
            // Same record as Compet+'s entry-privacy.service.js: never published under the archer's name.
            // Canonical key 'gdpr.optout.<EnId>' scoped to the competition (the legacy 'optout.' key is
            // only migrated by Compet+ when global, so it would be lost there).
            cs_param_set('CompetPlusPrivacy', 'gdpr.optout.' . $enId, $t, '1');
        }
    } catch (Throwable $e) {
        if ($created) {
            deleteArcher($enId);
        }
        throw $e;
    }
    return $enId;
}

// ── Targets → inscriptions ─────────────────────────────────────────────────

function cs_targets_items(int $tid, ?array $data = null): array
{
    $t = (int)$tid;
    $links = cs_links($tid);
    $sessionIds = [];
    if ($data) {
        $s = $data['competition']['sessions'] ?? [];
        usort($s, fn($a, $b) => (int)($a['sortOrder'] ?? 0) <=> (int)($b['sortOrder'] ?? 0));
        foreach ($s as $i => $row) {
            $sessionIds[$i + 1] = (string)$row['id'];
        }
    }
    $items = [];
    foreach (cs_rows("SELECT e.EnId, e.EnCode, q.QuSession, q.QuTarget, q.QuLetter FROM Entries e INNER JOIN Qualifications q ON q.QuId=e.EnId
        WHERE e.EnTournament=$t AND e.EnAthlete=1 ORDER BY e.EnId") as $r) {
        $label = cs_target_label((int)$r['QuTarget'], (string)$r['QuLetter']);
        if (isset($links[(string)$r['EnId']])) {
            $items[] = ['entryId' => $links[(string)$r['EnId']], 'targetNumber' => $label];
        } elseif (trim($r['EnCode']) !== '') {
            $item = ['fftaLicence' => trim($r['EnCode']), 'targetNumber' => $label];
            if (isset($sessionIds[(int)$r['QuSession']])) {
                $item['sessionId'] = $sessionIds[(int)$r['QuSession']];
            }
            $items[] = $item;
        }
    }
    return $items;
}

/** Sends the targets; with $onlyIfChanged, nothing is sent when they have not changed since last time. */
function cs_push_targets(int $tid, bool $onlyIfChanged = false): array
{
    $data = cs_fetch_competition($tid); // also checks the token, gives the session ids
    $items = cs_targets_items($tid, $data);
    $hash = md5(json_encode($items));
    $state = cs_state($tid);
    if ($onlyIfChanged && ($state['last']['targets']['hash'] ?? '') === $hash) {
        return ['skipped' => true];
    }
    $res = cs_insc('POST', '/api/v1/registrations/sync/targets', cs_token('inscriptions', $tid), ['targets' => $items]);
    $res = $res['data'] ?? $res;
    $placed = count(array_filter($items, fn($i) => $i['targetNumber'] !== null));
    $notFound = count($res['notFound'] ?? []);
    $msg = "$placed cible(s) envoyée(s), " . (int)($res['updated'] ?? 0) . ' inscription(s) mise(s) à jour' . ($notFound ? ", $notFound archer(s) inconnu(s) d’inscriptions" : '');
    cs_mark($tid, 'targets', true, $msg, ['hash' => $hash]);
    cs_log($tid, 'targets', 'ok', $msg);
    return ['sent' => count($items), 'placed' => $placed, 'updated' => (int)($res['updated'] ?? 0), 'notFound' => $res['notFound'] ?? []];
}

// ── Payments ↔ inscriptions (Greffe) ─────────────────────────────────────────

function cs_greffe_available(): bool
{
    $lib = dirname(__DIR__, 2) . '/greffe/lib/greffe.php';
    if (!is_file($lib)) {
        return false;
    }
    require_once $lib;
    return function_exists('grf_bundle');
}

/**
 * 1. Online payments (paid on inscriptions) become payments of the Greffe's cash desk, once
 *    (externalId insc:e:<entry> / insc:g:<club payment>), same records as Compet+'s Greffe.
 * 2. Archers settled at the desk are sent to inscriptions (fully paid people only, like Compet+).
 */
function cs_sync_payments(int $tid): array
{
    if (!cs_greffe_available()) {
        throw new RuntimeException('Le module Greffe n’est pas installé : il n’y a pas de caisse à synchroniser.');
    }
    $data = cs_fetch_competition($tid);
    $bundle = grf_bundle($tid);
    $ledger = \CompetplusModules\Greffe\Ledger::build($bundle);
    $people = [];
    foreach ($ledger['people'] as $p) {
        $people[strtoupper((string)$p['key'])] = $p;
    }
    $known = [];
    foreach ($bundle['payments'] as $p) {
        if (!empty($p['externalId'])) {
            $known[$p['externalId']] = true;
        }
    }
    $due = [];
    foreach ($people as $k => $p) {
        $due[$k] = (int)$p['balanceCents'];
    }
    $methods = ['cash', 'card', 'cheque', 'transfer', 'other'];
    $method = fn($m) => in_array($m, $methods, true) ? $m : 'other';
    $imported = 0;
    $unmatched = 0;
    $groups = [];
    foreach ($data['entries']['items'] ?? [] as $en) {
        if (($en['paymentStatus'] ?? '') !== 'paid') {
            continue;
        }
        $key = strtoupper(trim((string)($en['fftaLicence'] ?? '')));
        if (!isset($people[$key])) {
            $unmatched++;
            continue;
        }
        if (!empty($en['paymentGroupId'])) {
            $groups[$en['paymentGroupId']][] = $en;
            continue;
        }
        $ext = 'insc:e:' . $en['id'];
        // Only what the desk still expects: a payment sent from the desk comes back marked "paid"
        // online and must not be counted twice.
        $amount = min((int)($en['paidAmountCents'] ?? $en['priceCents'] ?? 0), max(0, $due[$key] ?? 0));
        if (isset($known[$ext]) || $amount <= 0) {
            continue;
        }
        $due[$key] -= $amount;
        $payment = ['id' => grf_record_id(), 'at' => (string)($en['paidAt'] ?? gmdate('c')), 'amountCents' => $amount, 'method' => $method($en['paymentMethod'] ?? ''),
            'reference' => '', 'note' => '', 'payer' => ['kind' => 'person', 'key' => $key, 'label' => (string)$people[$key]['name']],
            'allocations' => [['person' => $key, 'amountCents' => $amount]], 'source' => 'inscriptions', 'externalId' => $ext, 'by' => 'synchro'];
        grf_store_payment($tid, $bundle, $payment);
        $bundle['payments'][] = $payment;
        $known[$ext] = true;
        $imported++;
    }
    $groupInfo = array_column($data['payments']['clubPayments'] ?? [], null, 'id');
    foreach ($groups as $gid => $members) {
        $ext = 'insc:g:' . $gid;
        if (isset($known[$ext])) {
            continue;
        }
        $alloc = [];
        foreach ($members as $en) {
            $k = strtoupper(trim((string)$en['fftaLicence']));
            $amount = min((int)($en['priceCents'] ?? 0), max(0, $due[$k] ?? 0));
            if ($amount > 0) {
                $alloc[] = ['person' => $k, 'amountCents' => $amount];
                $due[$k] -= $amount;
            }
        }
        if (!$alloc) {
            continue;
        }
        $sum = array_sum(array_column($alloc, 'amountCents'));
        $g = $groupInfo[$gid] ?? [];
        $first = $people[$alloc[0]['person']];
        $payment = ['id' => grf_record_id(), 'at' => (string)($g['paidAt'] ?? gmdate('c')), 'amountCents' => $sum, 'method' => $method($g['method'] ?? ''),
            'reference' => (string)($g['reference'] ?? ''), 'note' => '', 'payer' => ['kind' => 'club', 'key' => (string)($first['club']['code'] ?? ''), 'label' => (string)($g['clubName'] ?? $first['club']['name'] ?? '')],
            'allocations' => $alloc, 'source' => 'inscriptions', 'externalId' => $ext, 'by' => 'synchro'];
        grf_store_payment($tid, $bundle, $payment);
        $bundle['payments'][] = $payment;
        $imported++;
    }
    // Desk → inscriptions.
    $bundle = grf_bundle($tid);
    $ledger = \CompetplusModules\Greffe\Ledger::build($bundle);
    $active = array_values(array_filter($bundle['payments'], fn($pay) => empty($pay['cancelledAt']) && ($pay['source'] ?? '') !== 'inscriptions'));
    $items = [];
    foreach ($ledger['people'] as $p) {
        if (empty($p['code']) || (int)$p['dueCents'] <= 0 || (int)$p['balanceCents'] > 0) {
            continue;
        }
        $desk = array_values(array_filter($active, fn($pay) => (bool)array_filter($pay['allocations'] ?? [], fn($a) => ($a['person'] ?? '') === $p['key'])));
        if (!$desk) {
            continue;
        }
        $amount = 0;
        foreach ($desk as $pay) {
            foreach ($pay['allocations'] ?? [] as $a) {
                if (($a['person'] ?? '') === $p['key']) {
                    $amount += (int)($a['amountCents'] ?? 0);
                }
            }
        }
        usort($desk, fn($a, $b) => strcmp((string)($a['at'] ?? ''), (string)($b['at'] ?? '')));
        $last = end($desk);
        $items[] = ['fftaLicence' => (string)$p['code'], 'method' => (string)($last['method'] ?? 'other'), 'amountCents' => $amount, 'paidAt' => (string)($last['at'] ?? '')];
    }
    $sent = 0;
    if ($items) {
        $res = cs_insc('POST', '/api/v1/registrations/sync/payments', cs_token('inscriptions', $tid), ['payments' => $items]);
        $res = $res['data'] ?? $res;
        $sent = (int)($res['updated'] ?? 0);
    }
    $msg = "$imported paiement(s) en ligne repris dans la Greffe" . ($unmatched ? ", $unmatched payé(s) en ligne absent(s) d’Ianseo" : '') . ', ' . count($items) . " archer(s) réglé(s) à la Greffe envoyé(s), $sent inscription(s) passée(s) à « payé »";
    cs_mark($tid, 'payments', true, $msg);
    cs_log($tid, 'payments', 'ok', $msg);
    return ['imported' => $imported, 'unmatched' => $unmatched, 'sentPeople' => count($items), 'updated' => $sent];
}
