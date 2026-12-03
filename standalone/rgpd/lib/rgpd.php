<?php
/**
 * RGPD — the archers of a competition who refuse the publication of their personal data, and
 * Ianseo's own PDF lists and results printed with those archers anonymised.
 *
 * Storage is Compet+'s (core/services/entry-privacy.service.js), so Compet+, this module and
 * competplus-sync read and write the same flag:
 *   ModulesParameters  MpModule 'CompetPlusPrivacy', MpParameter 'gdpr.optout.<EnId>',
 *                      MpTournament <the entry's competition>, MpValue '1' (refuses) or '0'.
 * One row per archer, so two writers never overwrite each other. The legacy shape
 * ('optout.<EnId>', MpTournament 0 or the competition) is still read; a change made here writes
 * the canonical row and sets the legacy one to '0', as Compet+'s own migration does.
 *
 * Anonymised like Compet+ (pdf-context.adapter.js, results-publish.mapper.js): the name becomes
 * "Archer #<EnId>", the given name, the licence and the birth date are blanked, the club stays.
 */

const RG_MODULE = 'CompetPlusPrivacy';
const RG_PREFIX = 'gdpr.optout.';
const RG_LEGACY = 'optout.';
const RG_LABEL = 'Archer #';

/**
 * The prints: key => [title, group, data builder, Ianseo chunk, right].
 * The builders and chunks are Ianseo's (Common/OrisFunctions.php, Common/pdf/chunks/), called the
 * way its own print pages call them, so the PDFs look exactly like Ianseo's.
 */
const RG_REPORTS = [
    'alpha' => ['Liste alphabétique des participants', 'Listes', 'alpha', 'Alphabetical.inc.php', 'part'],
    'session' => ['Liste par départ et cible', 'Listes', 'session', 'StartList.inc.php', 'part'],
    'country' => ['Liste par club', 'Listes', 'country', 'Country.inc.php', 'part'],
    'category' => ['Liste par catégorie', 'Listes', 'category', 'Category.inc.php', 'part'],
    'divclas' => ['Classement qualification par catégorie', 'Résultats', 'divclas', 'DivClasIndividual.inc.php', 'qual'],
    'qualind' => ['Classement qualification par épreuve', 'Résultats', 'qualind', 'QualIndividual.inc.php', 'qual'],
    'rankind' => ['Classement final individuel', 'Résultats', 'rankind', 'RankIndividual.inc.php', 'ind'],
    'divclasteam' => ['Classement des équipes par catégorie', 'Résultats', 'divclasteam', 'DivClasTeam.inc.php', 'qual'],
    'qualteam' => ['Classement qualification des équipes', 'Résultats', 'qualteam', 'QualTeam.inc.php', 'qual'],
    'rankteam' => ['Classement final des équipes', 'Résultats', 'rankteam', 'RankTeam.inc.php', 'team'],
    'medals' => ['Liste des médaillés', 'Résultats', 'medals', 'MedalList.inc.php', 'medal'],
];

function rg_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function rg_csrf_token(): string
{
    if (empty($_SESSION['rg_csrf'])) {
        $_SESSION['rg_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['rg_csrf'];
}

function rg_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

/**
 * Which archers refuse, from the stored rows (MpParameter, MpTournament, MpValue).
 * The canonical row of the competition wins; without one, the legacy row of the competition,
 * then the legacy global one. Returns [EnId => true] for the archers who refuse.
 */
function rg_resolve(array $rows, int $tid): array
{
    $canon = $legT = $leg0 = [];
    foreach ($rows as $r) {
        $p = (string)($r['MpParameter'] ?? '');
        $t = (int)($r['MpTournament'] ?? -1);
        $v = trim((string)($r['MpValue'] ?? '')) === '1';
        if (strpos($p, RG_PREFIX) === 0 && $t === $tid) {
            $id = substr($p, strlen(RG_PREFIX));
            if (ctype_digit($id)) {
                $canon[(int)$id] = $v;
            }
        } elseif (strpos($p, RG_LEGACY) === 0 && ($t === $tid || $t === 0)) {
            $id = substr($p, strlen(RG_LEGACY));
            if (ctype_digit($id)) {
                if ($t === $tid) {
                    $legT[(int)$id] = $v;
                } else {
                    $leg0[(int)$id] = $v;
                }
            }
        }
    }
    $all = $canon + $legT + $leg0; // + keeps the first: canonical, then legacy here, then global
    $all = array_filter($all);
    ksort($all);
    return $all;
}

function rg_flags(int $tid): array
{
    if ($tid <= 0) {
        return [];
    }
    $rows = rg_rows("SELECT MpParameter, MpTournament, MpValue FROM ModulesParameters
        WHERE MpModule=" . StrSafe_DB(RG_MODULE) . "
          AND ((MpParameter LIKE 'gdpr.optout.%' AND MpTournament=$tid)
            OR (MpParameter LIKE 'optout.%' AND MpTournament IN ($tid, 0)))");
    $flags = rg_resolve($rows, $tid);
    if (!$flags) {
        return [];
    }
    // only the archers of this competition (a legacy global row may name an archer of another one)
    $ids = implode(',', array_map('intval', array_keys($flags)));
    $mine = [];
    foreach (rg_rows("SELECT EnId FROM Entries WHERE EnTournament=$tid AND EnId IN ($ids)") as $r) {
        $mine[(int)$r['EnId']] = true;
    }
    return $mine;
}

/** Sets or clears the refusal of archers of the competition. Returns the number changed. */
function rg_set(int $tid, array $ids, bool $refuses): int
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
    if ($tid <= 0 || !$ids) {
        return 0;
    }
    $mine = [];
    foreach (rg_rows("SELECT EnId FROM Entries WHERE EnTournament=$tid AND EnId IN (" . implode(',', $ids) . ")") as $r) {
        $mine[] = (int)$r['EnId'];
    }
    $mod = StrSafe_DB(RG_MODULE);
    $val = StrSafe_DB($refuses ? '1' : '0');
    foreach ($mine as $id) {
        safe_w_sql("INSERT INTO ModulesParameters (MpModule, MpParameter, MpTournament, MpValue)
            VALUES ($mod, " . StrSafe_DB(RG_PREFIX . $id) . ", $tid, $val)
            ON DUPLICATE KEY UPDATE MpValue=$val");
        // the legacy row would otherwise still answer for a reader that only knows it
        safe_w_sql("UPDATE ModulesParameters SET MpValue='0' WHERE MpModule=$mod
            AND MpParameter=" . StrSafe_DB(RG_LEGACY . $id) . " AND MpTournament IN ($tid, 0) AND MpValue='1'");
    }
    return count($mine);
}

/** The archers of the competition, with their refusal. */
function rg_entries(int $tid): array
{
    if ($tid <= 0) {
        return [];
    }
    $flags = rg_flags($tid);
    $out = [];
    foreach (rg_rows("SELECT EnId, EnCode, EnFirstName, EnName, EnSex, EnDivision, EnClass, EnAthlete, EnStatus,
            CoCode, CoName, QuSession, QuTargetNo, QuTarget, QuLetter
        FROM Entries
        LEFT JOIN Countries ON CoId=EnCountry AND CoTournament=EnTournament
        LEFT JOIN Qualifications ON QuId=EnId
        WHERE EnTournament=$tid
        ORDER BY EnFirstName, EnName, EnId") as $r) {
        $id = (int)$r['EnId'];
        $out[] = [
            'id' => $id,
            'licence' => (string)$r['EnCode'],
            'family' => (string)$r['EnFirstName'], // Ianseo: EnFirstName holds the family name
            'given' => (string)$r['EnName'],
            'sex' => (int)$r['EnSex'],
            'div' => (string)$r['EnDivision'],
            'cls' => (string)$r['EnClass'],
            'athlete' => (int)$r['EnAthlete'] === 1,
            'clubCode' => (string)$r['CoCode'],
            'club' => (string)$r['CoName'],
            'session' => (int)$r['QuSession'],
            'target' => (int)$r['QuTarget'] > 0 ? (int)$r['QuTarget'] . (string)$r['QuLetter']
                : ltrim(substr((string)$r['QuTargetNo'], 1), '0'),
            'refuses' => !empty($flags[$id]),
        ];
    }
    return $out;
}

/* ---------- Anonymising Ianseo's print data ---------- */

function rg_norm(string $s): string
{
    $s = trim((string)preg_replace('/\s+/u', ' ', $s));
    return function_exists('mb_strtoupper') ? mb_strtoupper($s, 'UTF-8') : strtoupper($s);
}

/**
 * What the redactor needs to recognise the archers who refuse:
 *   ids    [EnId => true]
 *   people [{id, bib, names[]}] for the rows that carry no id (lists by name, medallists),
 *          recognised by their name (either order) and, when both have one, their licence.
 */
function rg_context(array $entries): array
{
    $ctx = ['ids' => [], 'people' => []];
    foreach ($entries as $e) {
        if (empty($e['refuses'])) {
            continue;
        }
        $id = (int)$e['id'];
        $fam = (string)$e['family'];
        $giv = (string)$e['given'];
        $names = array_values(array_unique(array_filter([
            rg_norm($fam . ' ' . $giv), rg_norm($giv . ' ' . $fam), $giv === '' ? rg_norm($fam) : '',
        ])));
        $ctx['ids'][$id] = true;
        $ctx['people'][] = ['id' => $id, 'bib' => rg_norm((string)$e['licence']), 'names' => $names];
    }
    return $ctx;
}

/** Lower-case key => real key, for a row (array or stdClass). */
function rg_keys($row): array
{
    $k = [];
    foreach ((is_object($row) ? get_object_vars($row) : $row) as $key => $v) {
        $k[strtolower((string)$key)] = $key;
    }
    return $k;
}

/** The EnId of the refusing archer this row is about, or 0. */
function rg_match(array $row, array $keys, array $ctx): int
{
    $get = fn($lk) => isset($keys[$lk]) && !is_array($row[$keys[$lk]]) && !is_object($row[$keys[$lk]]) ? (string)$row[$keys[$lk]] : '';
    // rows of Ianseo's rankings carry the entry id next to the names
    foreach (['id', 'enid', 'entryid'] as $ik) {
        $v = $get($ik);
        if ($v !== '' && ctype_digit($v) && (isset($keys['familyname']) || isset($keys['givenname']))) {
            return !empty($ctx['ids'][(int)$v]) ? (int)$v : 0;
        }
    }
    if (!$ctx['people']) {
        return 0;
    }
    $cands = [];
    if (($a = $get('athlete')) !== '') {
        $cands[] = rg_norm($a);
    }
    $fam = $get('familyname');
    $giv = $get('givenname') !== '' ? $get('givenname') : (isset($keys['familyname']) ? $get('name') : '');
    if ($fam !== '') {
        $cands[] = rg_norm($fam . ' ' . $giv);
        $cands[] = rg_norm($giv . ' ' . $fam);
    }
    if (!$cands) {
        return 0;
    }
    $bib = rg_norm($get('bib'));
    foreach ($ctx['people'] as $p) {
        if ($bib !== '' && $p['bib'] !== '' && $bib !== $p['bib']) {
            continue;
        }
        if (array_intersect($cands, $p['names'])) {
            return (int)$p['id'];
        }
    }
    return 0;
}

/** Replaces the personal fields of a refusing archer's row; leaves club, scores, ranks, targets. */
function rg_scrub(array $row, array $keys, int $id): array
{
    $label = RG_LABEL . $id;
    foreach ($keys as $lk => $k) {
        if (is_array($row[$k]) || is_object($row[$k])) {
            continue;
        }
        if (in_array($lk, ['athlete', 'familyname', 'familynameupper', 'tvname', 'fullname'], true)) {
            $row[$k] = $label;
        } elseif ($lk === 'givenname' || ($lk === 'name' && isset($keys['familyname']))) {
            $row[$k] = '';
        } elseif (in_array($lk, ['bib', 'localbib', 'encode', 'dob', 'birthdate', 'email', 'photo'], true)) {
            $row[$k] = '';
        }
    }
    return $row;
}

/**
 * Walks Ianseo's print data (stdClass objects and arrays, any depth) and anonymises every row
 * about an archer who refuses. Rows are recognised as "about a person" by a name field
 * (athlete / familyname / givenname); team, club and event rows are left as they are.
 */
function rg_redact($node, array $ctx, int &$hits = 0)
{
    if (empty($ctx['ids'])) {
        return $node;
    }
    $isObj = $node instanceof stdClass;
    if (!$isObj && !is_array($node)) {
        return $node;
    }
    $row = $isObj ? get_object_vars($node) : $node;
    $keys = rg_keys($row);
    if (isset($keys['athlete']) || isset($keys['familyname']) || isset($keys['givenname'])) {
        $id = rg_match($row, $keys, $ctx);
        if ($id) {
            $row = rg_scrub($row, $keys, $id);
            $hits++;
        }
    }
    foreach ($row as $k => $v) {
        if (is_array($v) || $v instanceof stdClass) {
            $row[$k] = rg_redact($v, $ctx, $hits);
        }
    }
    return $isObj ? (object)$row : $row;
}

function rg_is_hidden($row): bool
{
    $a = is_object($row) ? ($row->Athlete ?? '') : ($row['Athlete'] ?? '');
    return strpos((string)$a, RG_LABEL) === 0;
}

/**
 * Lists sorted by name would still show where a hidden archer's name sat: in the alphabetical
 * list they go to a last "#" group, in the lists by club or category to the end of their group.
 */
function rg_reorder(string $report, $data)
{
    if (!is_object($data) || empty($data->Data['Items']) || !is_array($data->Data['Items'])) {
        return $data;
    }
    $items = $data->Data['Items'];
    if ($report === 'alpha') {
        $hidden = [];
        $out = [];
        foreach ($items as $g => $rows) {
            $keep = [];
            foreach ((array)$rows as $r) {
                if (is_object($r) && rg_is_hidden($r)) {
                    $r->FirstLetter = '#';
                    $hidden[] = $r;
                } else {
                    $keep[] = $r;
                }
            }
            if ($keep) {
                $out[$g] = $keep;
            }
        }
        if ($hidden) {
            usort($hidden, fn($a, $b) => strnatcmp((string)$a->Athlete, (string)$b->Athlete));
            $out['#'] = $hidden;
        }
        $data->Data['Items'] = $out;
    } elseif ($report === 'country' || $report === 'category') {
        foreach ($items as $g => $rows) {
            if (!is_array($rows)) {
                continue;
            }
            $keep = $hidden = [];
            foreach ($rows as $r) {
                if (rg_is_hidden($r)) {
                    $hidden[] = $r;
                } else {
                    $keep[] = $r;
                }
            }
            $items[$g] = array_merge($keep, $hidden);
        }
        $data->Data['Items'] = $items;
    }
    return $data;
}

/** Ianseo's data for a print, built as its own print page builds it. */
function rg_report_data(string $report)
{
    switch ($report) {
        case 'alpha': return getStartListAlphabetical();
        case 'session': return getStartList();
        case 'country': return getStartListByCountries(false, isset($_REQUEST['Athletes']), $_REQUEST['MainOrder'] ?? false);
        case 'category': return getStartListCategory(false, $_REQUEST['MainOrder'] ?? false);
        case 'divclas': return getDivClasIndividual();
        case 'qualind': return getQualificationIndividual();
        case 'rankind': return getRankingIndividual();
        case 'divclasteam': return getDivClasTeam();
        case 'qualteam': return getQualificationTeam();
        case 'rankteam': return getRankingTeams();
        case 'medals': return getMedalList();
    }
    throw new InvalidArgumentException('Impression inconnue.');
}
