<?php
/**
 * Archers étrangers — archers without an FFTA licence, kept in a register of the module and
 * written into Ianseo's lookup table of their own country (LookUpEntries, LueIocCode = LUX, BEL…).
 *
 * Why: Ianseo fills an archer's sheet from a lookup table (Participants ▸ add an archer ▸ "Table de
 * consultation" + licence). Foreign archers usually have none, so organisers type them by hand
 * with a shared 999999 licence and the FFTA table: Ianseo then takes them for one archer (FFTA
 * export keeps one per session). With one licence per archer and their own country as lookup
 * table, the FFTA export writes 999999 for them (EnIocCode is not FRA) and keeps them all.
 *
 * The register (ModulesParameters, competition 0: lookup tables are shared by all competitions)
 * is the reference: Ianseo's "update lookup tables" deletes a whole country before reloading it,
 * so missing rows are written again each time the page loads (ae_sync).
 *
 * Pure helpers first (tested without a database), then database access.
 */

const AE_MODULE = 'ArchersEtrangers';

/** Countries offered first in the form; any other 3-letter IOC code is accepted. */
const AE_COUNTRIES = [
    'LUX' => 'Luxembourg', 'BEL' => 'Belgique', 'GER' => 'Allemagne', 'SUI' => 'Suisse',
    'ESP' => 'Espagne', 'ITA' => 'Italie', 'NED' => 'Pays-Bas', 'GBR' => 'Grande-Bretagne',
    'MON' => 'Monaco', 'AND' => 'Andorre', 'POR' => 'Portugal', 'AUT' => 'Autriche',
    'IRL' => 'Irlande', 'POL' => 'Pologne', 'CZE' => 'Tchéquie', 'DEN' => 'Danemark',
    'SWE' => 'Suède', 'NOR' => 'Norvège', 'FIN' => 'Finlande', 'USA' => 'États-Unis',
    'CAN' => 'Canada', 'MAR' => 'Maroc', 'TUN' => 'Tunisie', 'ALG' => 'Algérie',
];

// ── Pure helpers ───────────────────────────────────────────────────────────

/** IOC code: 3 capital letters, never FRA (French archers belong to the FFTA table). */
function ae_ioc(string $s): string
{
    $s = strtoupper(trim($s));
    if (!preg_match('/^[A-Z]{3}$/', $s)) {
        throw new InvalidArgumentException('Code pays : 3 lettres, par exemple LUX ou BEL.');
    }
    if ($s === 'FRA') {
        throw new InvalidArgumentException('Les archers français sont dans la table FFTA d’Ianseo : choisissez le pays de l’archer.');
    }
    return $s;
}

/** A licence as typed: capitals, digits, dash, at most 20 characters; 999999 is refused. */
function ae_licence(string $s): string
{
    $s = strtoupper(preg_replace('/\s+/', '', $s));
    if ($s === '' || !preg_match('/^[A-Z0-9-]{1,20}$/', $s)) {
        throw new InvalidArgumentException('Licence : lettres, chiffres ou tiret, 20 caractères au plus.');
    }
    if (ae_placeholder($s)) {
        throw new InvalidArgumentException('« ' . $s . ' » est un numéro générique : laissez la licence vide pour que le module en propose un unique.');
    }
    return $s;
}

/** Licences that are not a real one: empty or only 9s (999999, 9999999…). */
function ae_placeholder(string $code): bool
{
    $code = trim($code);
    return $code === '' || (bool)preg_match('/^9+$/', $code);
}

/**
 * Next unique number for a country: IOC + 4 digits (LUX0001, LUX0002…), the first one not in
 * $taken. Letters first, so it can never be mistaken for an FFTA licence (digits + a letter).
 */
function ae_next_code(string $ioc, array $taken): string
{
    $set = array_flip(array_map('strtoupper', $taken));
    for ($n = 1; $n < 100000; $n++) {
        $code = $ioc . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
        if (!isset($set[$code])) {
            return $code;
        }
    }
    throw new RuntimeException('Plus de numéro libre pour ' . $ioc . '.');
}

/** Club code from its name when none is given: capitals and digits, 10 characters at most. */
function ae_club_code(string $name): string
{
    $ascii = function_exists('iconv') ? (string)@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : $name;
    $code = substr(preg_replace('/[^A-Z0-9]+/', '', strtoupper($ascii)), 0, 10);
    return $code !== '' ? $code : 'CLUB';
}

/** Country guessed from a club's names (Ianseo "Countries" row), '' when nothing matches. */
function ae_guess_ioc(string ...$names): string
{
    $text = ' ' . strtoupper(implode(' ', $names)) . ' ';
    $words = [
        'LUX' => ['LUXEMBOURG', 'LUX', 'LETZEBUERG'], 'BEL' => ['BELGIQUE', 'BELGIUM', 'BEL', 'BELGIE'],
        'GER' => ['ALLEMAGNE', 'GERMANY', 'DEUTSCHLAND', 'GER'], 'SUI' => ['SUISSE', 'SCHWEIZ', 'SWITZERLAND', 'SUI'],
        'ESP' => ['ESPAGNE', 'ESPANA', 'SPAIN', 'ESP'], 'ITA' => ['ITALIE', 'ITALIA', 'ITALY', 'ITA'],
        'NED' => ['PAYS-BAS', 'PAYS BAS', 'NEDERLAND', 'NETHERLANDS', 'NED'], 'MON' => ['MONACO', 'MON'],
        'AND' => ['ANDORRE', 'ANDORRA'], 'POR' => ['PORTUGAL', 'POR'], 'GBR' => ['GRANDE-BRETAGNE', 'ROYAUME-UNI', 'GBR', 'ENGLAND'],
    ];
    foreach ($words as $ioc => $list) {
        foreach ($list as $w) {
            if (preg_match('/(^|[^A-Z])' . preg_quote($w, '/') . '([^A-Z]|$)/', $text)) {
                return $ioc;
            }
        }
    }
    return '';
}

/**
 * Validates and normalises an archer coming from the form. $taken: licences already used in
 * that country (register + Ianseo table), for the unique number. Returns the archer to store.
 */
function ae_build(array $in, array $taken): array
{
    $ioc = ae_ioc((string)($in['ioc'] ?? ''));
    $family = trim((string)($in['family'] ?? ''));
    $given = trim((string)($in['given'] ?? ''));
    if ($family === '' || $given === '') {
        throw new InvalidArgumentException('Nom et prénom sont obligatoires.');
    }
    $raw = trim((string)($in['licence'] ?? ''));
    $generated = $raw === '';
    $licence = $generated ? ae_next_code($ioc, $taken) : ae_licence($raw);
    if (!$generated && in_array($licence, array_map('strtoupper', $taken), true)) {
        throw new InvalidArgumentException('La licence ' . $licence . ' existe déjà pour ' . $ioc . '.');
    }
    $dob = trim((string)($in['dob'] ?? ''));
    if ($dob !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob) || !checkdate((int)substr($dob, 5, 2), (int)substr($dob, 8, 2), (int)substr($dob, 0, 4)))) {
        throw new InvalidArgumentException('Date de naissance invalide.');
    }
    $clubName = trim((string)($in['clubName'] ?? ''));
    $clubCode = strtoupper(trim((string)($in['clubCode'] ?? '')));
    if ($clubCode === '' && $clubName !== '') {
        $clubCode = ae_club_code($clubName);
    }
    if ($clubCode !== '' && !preg_match('/^[A-Z0-9 _.-]{1,10}$/', $clubCode)) {
        throw new InvalidArgumentException('Code du club : 10 caractères au plus (lettres, chiffres).');
    }
    $div = strtoupper(trim((string)($in['div'] ?? '')));
    $cls = strtoupper(trim((string)($in['cls'] ?? '')));
    if (!preg_match('/^[A-Z0-9]{0,4}$/', $div) || !preg_match('/^[A-Z0-9]{0,6}$/', $cls)) {
        throw new InvalidArgumentException('Arme ou catégorie invalide.');
    }
    return [
        'ioc' => $ioc, 'licence' => $licence, 'generated' => $generated,
        'family' => mb_substr($family, 0, 60), 'given' => mb_substr($given, 0, 30),
        'sex' => (int)($in['sex'] ?? 0) === 1 ? 1 : 0, 'dob' => $dob,
        'clubCode' => $clubCode, 'clubName' => mb_substr($clubName !== '' ? $clubName : $clubCode, 0, 80),
        'div' => $div, 'cls' => $cls,
    ];
}

/** Key of an archer in the register. */
function ae_key(array $a): string
{
    return $a['ioc'] . '|' . $a['licence'];
}

/** The LookUpEntries row Ianseo reads to fill an archer's sheet. */
function ae_lookup_row(array $a): array
{
    return [
        'LueCode' => $a['licence'], 'LueIocCode' => $a['ioc'],
        'LueFamilyName' => $a['family'], 'LueName' => $a['given'],
        'LueSex' => (int)$a['sex'], 'LueClassified' => 1, 'LueCtrlCode' => $a['dob'] !== '' ? $a['dob'] : null,
        'LueCountry' => $a['clubCode'], 'LueCoDescr' => $a['clubName'], 'LueCoShort' => mb_substr($a['clubName'], 0, 30),
        'LueCountry2' => '', 'LueCoDescr2' => '', 'LueCoShort2' => '', 'LueCountry3' => '', 'LueCoDescr3' => '', 'LueCoShort3' => '',
        'LueDivision' => $a['div'], 'LueClass' => $a['cls'], 'LueSubClass' => '',
        'LueStatus' => 0, 'LueStatusValidUntil' => '0000-00-00', 'LueDefault' => 1, 'LueNameOrder' => 0,
    ];
}

// ── Database ───────────────────────────────────────────────────────────────

function ae_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function ae_csrf_token(): string
{
    if (empty($_SESSION['ae_csrf'])) {
        $_SESSION['ae_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['ae_csrf'];
}

function ae_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

function ae_register(): array
{
    $rows = ae_rows('SELECT MpValue FROM ModulesParameters WHERE MpModule=' . StrSafe_DB(AE_MODULE) . " AND MpParameter='archers' AND MpTournament=0");
    $data = $rows ? json_decode((string)$rows[0]['MpValue'], true) : null;
    return is_array($data) && isset($data['archers']) && is_array($data['archers']) ? $data['archers'] : [];
}

function ae_register_save(array $archers): void
{
    ksort($archers);
    safe_w_sql('REPLACE INTO ModulesParameters (MpModule, MpParameter, MpTournament, MpValue) VALUES ('
        . StrSafe_DB(AE_MODULE) . ", 'archers', 0, "
        . StrSafe_DB(json_encode(['v' => 1, 'archers' => $archers], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ')');
}

/** Licences already used in a country: the register and whatever Ianseo's table holds. */
function ae_taken(string $ioc, array $register): array
{
    $out = [];
    foreach ($register as $a) {
        if ($a['ioc'] === $ioc) {
            $out[] = $a['licence'];
        }
    }
    foreach (ae_rows('SELECT DISTINCT LueCode FROM LookUpEntries WHERE LueIocCode=' . StrSafe_DB($ioc)) as $r) {
        $out[] = (string)$r['LueCode'];
    }
    return array_values(array_unique($out));
}

/** Countries for which Ianseo downloads an official table (its update replaces the whole country). */
function ae_official_countries(): array
{
    return array_map(fn($r) => (string)$r['LupIocCode'], ae_rows('SELECT LupIocCode FROM LookUpPaths'));
}

function ae_write(array $a): void
{
    $row = ae_lookup_row($a);
    $cols = [];
    $vals = [];
    foreach ($row as $k => $v) {
        $cols[] = $k;
        $vals[] = $v === null ? 'NULL' : (is_int($v) ? (string)$v : StrSafe_DB($v));
    }
    safe_w_sql('REPLACE INTO LookUpEntries (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ')');
}

/** Removes an archer's rows from Ianseo's table (every division / class it may have had). */
function ae_unwrite(array $a): void
{
    safe_w_sql('DELETE FROM LookUpEntries WHERE LueCode=' . StrSafe_DB($a['licence']) . ' AND LueIocCode=' . StrSafe_DB($a['ioc']));
}

/**
 * Writes again the archers Ianseo's table lost (an update of the lookup tables deletes a whole
 * country first). Returns how many were missing.
 */
function ae_sync(array $register): int
{
    if (!$register) {
        return 0;
    }
    $have = [];
    $iocs = array_unique(array_map(fn($a) => $a['ioc'], $register));
    foreach (ae_rows('SELECT LueCode, LueIocCode FROM LookUpEntries WHERE LueIocCode IN (' . implode(',', array_map('StrSafe_DB', $iocs)) . ')') as $r) {
        $have[$r['LueIocCode'] . '|' . strtoupper((string)$r['LueCode'])] = true;
    }
    $n = 0;
    foreach ($register as $a) {
        if (!isset($have[ae_key($a)])) {
            ae_write($a);
            $n++;
        }
    }
    return $n;
}

/** Divisions and classes of the open competition, for the form's lists. */
function ae_profiles(int $tid): array
{
    if (!$tid) {
        return ['divisions' => [], 'classes' => []];
    }
    return [
        'divisions' => array_map(fn($r) => ['id' => $r['DivId'], 'name' => $r['DivDescription']],
            ae_rows('SELECT DivId, DivDescription FROM Divisions WHERE DivTournament=' . $tid . ' AND DivAthlete=1 ORDER BY DivViewOrder')),
        'classes' => array_map(fn($r) => ['id' => $r['ClId'], 'name' => $r['ClDescription'], 'sex' => (int)$r['ClSex']],
            ae_rows('SELECT ClId, ClDescription, ClSex FROM Classes WHERE ClTournament=' . $tid . ' AND ClAthlete=1 ORDER BY ClViewOrder')),
    ];
}

/**
 * Archers of the open competition that concern the module: a generic licence (empty, 999999…),
 * no lookup table ("vide"), or a lookup table other than FRA. Ianseo: EnFirstName holds the family name, EnName the given one.
 */
function ae_entries(int $tid): array
{
    if (!$tid) {
        return [];
    }
    $out = [];
    foreach (ae_rows('SELECT EnId, EnCode, EnIocCode, EnFirstName, EnName, EnSex, EnDob, EnDivision, EnClass,
            CoCode, CoName, CoNameComplete
        FROM Entries LEFT JOIN Countries ON CoId=EnCountry AND CoTournament=EnTournament
        WHERE EnTournament=' . $tid . ' AND EnAthlete=1 ORDER BY EnFirstName, EnName') as $r) {
        $placeholder = ae_placeholder((string)$r['EnCode']);
        $ioc = (string)$r['EnIocCode'];
        if (!$placeholder && $ioc === 'FRA') {
            continue; // a real FFTA licence
        }
        $out[] = [
            'id' => (int)$r['EnId'], 'licence' => (string)$r['EnCode'], 'ioc' => $ioc,
            'family' => (string)$r['EnFirstName'], 'given' => (string)$r['EnName'], 'sex' => (int)$r['EnSex'],
            'dob' => $r['EnDob'] && $r['EnDob'] !== '0000-00-00' ? (string)$r['EnDob'] : '',
            'div' => (string)$r['EnDivision'], 'cls' => (string)$r['EnClass'],
            'clubCode' => (string)$r['CoCode'], 'clubName' => (string)($r['CoNameComplete'] ?: $r['CoName']),
            'placeholder' => $placeholder,
            // to file in a country's table: generic licence, or no table at all ("vide")
            'todo' => $placeholder || $ioc === '',
            'guess' => ae_guess_ioc((string)$r['CoName'], (string)$r['CoNameComplete'], (string)$r['CoCode']),
        ];
    }
    return $out;
}

/**
 * Gives archers of the competition their own licence and lookup table, and adds them to the
 * register. $items: [{id, ioc, licence (empty = unique number)}]. Returns [converted, messages].
 */
function ae_convert(int $tid, array $items): array
{
    $register = ae_register();
    $byId = [];
    foreach (ae_entries($tid) as $e) {
        $byId[$e['id']] = $e;
    }
    // Everything is checked before anything is written: one bad line changes nothing.
    $todo = [];
    foreach ($items as $it) {
        $e = $byId[(int)($it['id'] ?? 0)] ?? null;
        if (!$e || !$e['todo']) {
            continue;
        }
        $ioc = ae_ioc((string)($it['ioc'] ?? ''));
        try {
            $a = ae_build([
                'ioc' => $ioc, 'licence' => (string)($it['licence'] ?? ''), 'family' => $e['family'], 'given' => $e['given'],
                'sex' => $e['sex'], 'dob' => $e['dob'], 'clubCode' => $e['clubCode'], 'clubName' => $e['clubName'],
                'div' => $e['div'], 'cls' => $e['cls'],
            ], ae_taken($ioc, $register));
        } catch (InvalidArgumentException $x) {
            throw new InvalidArgumentException($e['family'] . ' ' . $e['given'] . ' : ' . $x->getMessage());
        }
        $a['created'] = date('c');
        $register[ae_key($a)] = $a;           // next unique numbers skip this one
        $todo[] = [$e, $a];
    }
    $done = [];
    foreach ($todo as [$e, $a]) {
        ae_write($a);
        safe_w_sql('UPDATE Entries SET EnCode=' . StrSafe_DB($a['licence']) . ', EnIocCode=' . StrSafe_DB($a['ioc'])
            . ' WHERE EnId=' . (int)$e['id'] . ' AND EnTournament=' . $tid);
        $done[] = $a['family'] . ' ' . $a['given'] . ' → ' . $a['licence'] . ' (' . $a['ioc'] . ')';
    }
    if ($done) {
        ae_register_save($register);
    }
    return $done;
}
