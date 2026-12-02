<?php
/**
 * Greffe — data access. Same records as Compet+'s desk (features/greffe) and Quiver+'s
 * (api/v1/features/app/GreffeApp.php), so the three work on one cash desk:
 *
 *   ModulesParameters, MpModule "CompetPlusGreffe", MpTournament = the competition, JSON values:
 *     cfg          tariffs, documents, requireDocuments, organizer, invoicePrefix
 *     p.<licence>  {checkedInAt, documents: {id: bool}, note}
 *     pay.<id>     {id, at, amountCents, method, methodLabel?, reference, note, payer, allocations, source, by, cancelledAt?}
 *     inv.seq      last invoice number;  inv.<n>  frozen invoice
 *   Ianseo: AccEntries operation 1 = welcomed, operation 3 = paid (one row per départ),
 *           Entries.EnPays = 0 = exempt.
 *
 * Amounts come from lib/Ledger.php, a copy of Compet+'s (tools/sync-ledger.sh).
 */

use CompetplusModules\Greffe\Ledger;

require_once __DIR__ . '/Ledger.php';

const GRF_MODULE = 'CompetPlusGreffe';
const GRF_NO_CLASS = '#AUCUNE'; // never a class code (ClId is at most 6 characters)
const GRF_DEFAULT_DOCUMENTS = [['id' => 'licence', 'label' => '', 'required' => true], ['id' => 'medical', 'label' => '', 'required' => false]];
const GRF_DOCUMENT_LABELS = ['licence' => 'Licence', 'medical' => 'Certificat médical'];
const GRF_METHOD_LABELS = ['cash' => 'Espèces', 'card' => 'Carte', 'cheque' => 'Chèque', 'transfer' => 'Virement', 'other' => 'Autre'];
const GRF_SOURCE_LABELS = ['ianseo-greffe' => 'Module Greffe', 'greffe' => 'Compet+', 'quiverplus' => 'Quiver+', 'inscriptions' => 'Inscriptions en ligne'];

function grf_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function grf_csrf_token(): string
{
    if (empty($_SESSION['grf_csrf'])) {
        $_SESSION['grf_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['grf_csrf'];
}

function grf_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

function grf_user(): string
{
    return mb_substr((string)($_SESSION['AUTH_User'] ?? $_SESSION['AUTH_USER'] ?? ''), 0, 60);
}

// ── Reading ────────────────────────────────────────────────────────────────

/** Raw rows, same query and shape as Compet+'s Greffe\Model::bundle(). */
function grf_raw(int $tid): array
{
    $t = (int)$tid;
    $mod = StrSafe_DB(GRF_MODULE);
    return [
        'tournament' => grf_rows("SELECT ToId, ToCode, ToName, ToWhere, ToWhenFrom, ToWhenTo, ToCurrency FROM Tournament WHERE ToId=$t")[0] ?? null,
        'entries' => grf_rows("SELECT e.EnId, e.EnCode, e.EnFirstName, e.EnName, e.EnDivision, e.EnClass, e.EnAgeClass, e.EnPays, e.EnStatus, q.QuSession, q.QuTargetNo, c.CoCode, c.CoName
            FROM Entries e LEFT JOIN Qualifications q ON q.QuId=e.EnId LEFT JOIN Countries c ON c.CoId=e.EnCountry
            WHERE e.EnTournament=$t AND e.EnAthlete=1"),
        'sessions' => grf_rows("SELECT SesOrder, SesName, SesDtStart FROM Session WHERE SesTournament=$t AND SesType='Q' ORDER BY SesOrder"),
        'accPrices' => grf_rows("SELECT APDivClass, APPrice FROM AccPrice WHERE APTournament=$t"),
        'acc' => grf_rows("SELECT AEId, AEOperation FROM AccEntries WHERE AETournament=$t AND AEOperation IN (1, 3)"),
        'parameters' => grf_rows("SELECT MpParameter, MpValue FROM ModulesParameters WHERE MpModule=$mod AND MpTournament=$t"),
    ];
}

function grf_bundle(int $tid): array
{
    $bundle = Ledger::shape(grf_raw($tid));
    if (!is_array($bundle['config']['documents'] ?? null)) {
        $bundle['config']['documents'] = GRF_DEFAULT_DOCUMENTS; // same default list as Compet+
    }
    return $bundle;
}

function grf_invoices(int $tid): array
{
    $out = [];
    foreach (grf_rows('SELECT MpParameter, MpValue FROM ModulesParameters WHERE MpModule=' . StrSafe_DB(GRF_MODULE) . ' AND MpTournament=' . (int)$tid . " AND MpParameter LIKE 'inv.%' AND MpParameter<>'inv.seq'") as $row) {
        $inv = json_decode((string)$row['MpValue'], true);
        if (is_array($inv)) {
            $out[] = $inv;
        }
    }
    usort($out, fn($a, $b) => (int)($b['seq'] ?? 0) - (int)($a['seq'] ?? 0));
    return $out;
}

/**
 * Athlete classes of the competition with their age range (Ianseo's Divisions × Classes set-up):
 * the set-up wizard proposes tariffs from these ages.
 */
function grf_classes(int $tid): array
{
    $t = (int)$tid;
    return array_map(fn($r) => [
        'id' => (string)$r['ClId'], 'label' => (string)($r['ClDescription'] ?? ''), 'from' => (int)$r['ClAgeFrom'], 'to' => (int)$r['ClAgeTo'],
        'entries' => (int)$r['n'],
    ], grf_rows("SELECT ClId, ClDescription, ClAgeFrom, ClAgeTo, (SELECT COUNT(*) FROM Entries WHERE EnTournament=$t AND EnClass=ClId AND EnAthlete=1) AS n
        FROM Classes WHERE ClTournament=$t AND ClAthlete='1' ORDER BY ClViewOrder, ClId"));
}

function grf_find_person(array $ledger, string $key): array
{
    foreach ($ledger['people'] as $person) {
        if ($person['key'] === $key || $person['key'] === strtoupper(trim($key))) {
            return $person;
        }
    }
    throw new InvalidArgumentException('Archer introuvable dans cette compétition.');
}

function grf_find_club(array $ledger, string $code): array
{
    foreach ($ledger['clubs'] as $club) {
        if ($club['code'] === $code) {
            return $club;
        }
    }
    throw new InvalidArgumentException('Club introuvable dans cette compétition.');
}

/** Everything the screen shows, already computed (the browser never prices anything). */
function grf_desk(int $tid): array
{
    $bundle = grf_bundle($tid);
    $ledger = Ledger::build($bundle);
    $payments = $bundle['payments'];
    usort($payments, fn($a, $b) => strcmp((string)($b['at'] ?? ''), (string)($a['at'] ?? '')));
    return [
        'tournament' => $bundle['tournament'],
        'sessions' => $bundle['sessions'],
        'config' => $bundle['config'],
        'accPrices' => $bundle['accPrices'],
        'classes' => grf_classes($tid),
        'organizerHint' => (string)(grf_rows('SELECT ToComDescr FROM Tournament WHERE ToId=' . (int)$tid)[0]['ToComDescr'] ?? ''),
        'people' => $ledger['people'],
        'clubs' => $ledger['clubs'],
        'totals' => $ledger['totals'],
        'payments' => array_map('grf_payment_view', $payments),
        'invoices' => array_map(fn($i) => ['seq' => $i['seq'] ?? 0, 'number' => $i['number'] ?? '', 'payer' => $i['payer'] ?? [], 'totalCents' => $i['totalCents'] ?? 0, 'issuedAt' => $i['issuedAt'] ?? ''], grf_invoices($tid)),
        'report' => grf_report($bundle, $ledger),
    ];
}

function grf_payment_view(array $p): array
{
    $method = (string)($p['method'] ?? 'other');
    $label = GRF_METHOD_LABELS[$method] ?? 'Autre';
    if ($method === 'other' || !isset(GRF_METHOD_LABELS[$method])) {
        $label = trim((string)($p['methodLabel'] ?? '')) ?: ($method !== 'other' ? $method : 'Autre');
    }
    $p['methodText'] = $label;
    $p['sourceText'] = GRF_SOURCE_LABELS[(string)($p['source'] ?? '')] ?? (string)($p['source'] ?? '');
    return $p;
}

// ── Financial report ───────────────────────────────────────────────────────

function grf_report(array $bundle, array $ledger): array
{
    $byTariff = [];
    $exemptCents = 0;
    $departures = 0;
    foreach ($ledger['people'] as $person) {
        foreach ($person['departures'] as $d) {
            $departures++;
            if ($d['exempt']) {
                $exemptCents += $d['listPriceCents'];
            }
            $label = $d['exempt'] ? 'Exonéré' : ($d['unpriced'] ? 'Sans prix' : ($d['tariffLabel'] !== '' ? $d['tariffLabel'] : 'Grille Ianseo'));
            $k = $label . '|' . $d['rank'];
            $byTariff[$k] ??= ['tariff' => $label, 'rank' => $d['rank'], 'departures' => 0, 'dueCents' => 0, 'paidCents' => 0];
            $byTariff[$k]['departures']++;
            $byTariff[$k]['dueCents'] += $d['priceCents'];
            $byTariff[$k]['paidCents'] += min($d['paidCents'], $d['priceCents']);
        }
    }
    ksort($byTariff, SORT_NATURAL);
    $methods = [];
    $active = array_filter($bundle['payments'], fn($p) => empty($p['cancelledAt']));
    foreach ($active as $p) {
        $view = grf_payment_view($p);
        $k = $view['methodText'];
        $methods[$k] ??= ['method' => $k, 'count' => 0, 'amountCents' => 0];
        $methods[$k]['count']++;
        $methods[$k]['amountCents'] += (int)($p['amountCents'] ?? 0);
    }
    $sources = [];
    foreach ($active as $p) {
        $k = GRF_SOURCE_LABELS[(string)($p['source'] ?? '')] ?? ((string)($p['source'] ?? '') ?: 'Autre');
        $sources[$k] = ($sources[$k] ?? 0) + (int)($p['amountCents'] ?? 0);
    }
    $byKey = array_column($ledger['people'], null, 'key');
    return [
        'dueCents' => $ledger['totals']['dueCents'],
        'collectedCents' => $ledger['totals']['collectedCents'],
        'outstandingCents' => $ledger['totals']['outstandingCents'],
        'creditCents' => array_sum(array_column($ledger['clubs'], 'creditCents')) + array_sum(array_map(fn($p) => max(0, -$p['balanceCents']), $ledger['people'])),
        'exemptCents' => $exemptCents,
        'people' => count($ledger['people']),
        'departures' => $departures,
        'unpriced' => $ledger['totals']['unpriced'],
        'cancelled' => count($bundle['payments']) - count($active),
        'byMethod' => array_values($methods),
        'bySource' => $sources,
        'byTariff' => array_values($byTariff),
        'byClub' => array_map(fn($c) => [
            'code' => $c['code'], 'name' => $c['name'], 'people' => count($c['people']),
            'dueCents' => $c['dueCents'], 'paidCents' => $c['paidCents'], 'creditCents' => $c['creditCents'], 'balanceCents' => $c['balanceCents'],
            'departures' => array_sum(array_map(fn($k) => count($byKey[$k]['departures'] ?? []), $c['people'])),
        ], $ledger['clubs']),
    ];
}

// ── Writing ────────────────────────────────────────────────────────────────

function grf_put(int $tid, string $parameter, $value): void
{
    $json = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    safe_w_sql('INSERT INTO ModulesParameters (MpModule, MpParameter, MpTournament, MpValue) VALUES ('
        . StrSafe_DB(GRF_MODULE) . ', ' . StrSafe_DB($parameter) . ', ' . (int)$tid . ', ' . StrSafe_DB($json) . ')'
        . ' ON DUPLICATE KEY UPDATE MpValue=VALUES(MpValue)');
}

/** Only entries of this competition. */
function grf_entry_ids(int $tid, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return [];
    }
    return array_map(fn($r) => (int)$r['EnId'], grf_rows('SELECT EnId FROM Entries WHERE EnTournament=' . (int)$tid . ' AND EnId IN (' . implode(',', $ids) . ')'));
}

/** AccEntries mark (1 = welcomed, 3 = paid) on / off for some Entries rows. */
function grf_acc(int $tid, int $operation, array $on, array $off): void
{
    $ip = (int)sprintf('%u', ip2long($_SERVER['REMOTE_ADDR'] ?? '') ?: 0);
    $when = StrSafe_DB(date('Y-m-d H:i:s'));
    foreach (grf_entry_ids($tid, $on) as $id) {
        safe_w_sql("INSERT INTO AccEntries (AEId, AEOperation, AETournament, AEWhen, AEFromIp, AERapp) VALUES ($id, $operation, " . (int)$tid . ", $when, $ip, 0)"
            . ' ON DUPLICATE KEY UPDATE AEWhen=VALUES(AEWhen), AEFromIp=VALUES(AEFromIp)');
    }
    foreach (grf_entry_ids($tid, $off) as $id) {
        safe_w_sql("DELETE FROM AccEntries WHERE AEId=$id AND AEOperation=$operation AND AETournament=" . (int)$tid);
    }
}

function grf_record_id(): string
{
    return bin2hex(random_bytes(6));
}

/** Stores a payment (new or cancelled) and moves Ianseo's "paid" marks départ by départ. */
function grf_store_payment(int $tid, array $bundle, array $payment): void
{
    $before = Ledger::build($bundle);
    $bundle['payments'] = array_values(array_filter($bundle['payments'], fn($row) => ($row['id'] ?? '') !== $payment['id']));
    $bundle['payments'][] = $payment;
    $changes = Ledger::paymentChanges($before, Ledger::build($bundle));
    grf_put($tid, 'pay.' . $payment['id'], $payment);
    grf_acc($tid, 3, $changes['paid'], $changes['unpaid']);
}

/**
 * Takes a payment. $kind: person (key = licence) or club (key = club code).
 * $entryIds: the départs ticked (null = everything still owed). Without an amount, exactly
 * what those départs owe. A person paying more keeps a credit; a club's extra stays a club credit.
 */
function grf_pay(int $tid, string $kind, string $key, ?array $entryIds, string $method, string $methodLabel, string $reference, ?int $amountCents, array $keys = []): array
{
    $bundle = grf_bundle($tid);
    $ledger = Ledger::build($bundle);
    if ($kind === 'person') {
        $people = [grf_find_person($ledger, $key)];
        $payer = ['kind' => 'person', 'key' => $people[0]['key'], 'label' => $people[0]['name']];
    } elseif ($kind === 'club') {
        $club = grf_find_club($ledger, $key);
        $byKey = array_column($ledger['people'], null, 'key');
        $people = array_map(fn($k) => $byKey[$k], $club['people']);
        $payer = ['kind' => 'club', 'key' => $club['code'], 'label' => $club['name']];
    } elseif ($kind === 'group') {
        // Several archers, possibly from several clubs: same payer kind as Quiver+'s selections.
        $people = [];
        foreach (array_unique($keys) as $k) {
            $people[] = grf_find_person($ledger, $k);
        }
        if (!$people) {
            throw new InvalidArgumentException('Aucun archer sélectionné.');
        }
        $names = array_column($people, 'name');
        $payer = ['kind' => 'group', 'key' => '', 'label' => count($names) <= 3 ? implode(', ', $names) : count($names) . ' archers'];
    } else {
        throw new InvalidArgumentException('Payeur inconnu.');
    }
    $owed = Ledger::owed($people, $entryIds);
    $amount = $amountCents === null ? $owed : max(0, $amountCents);
    if ($amount <= 0) {
        throw new InvalidArgumentException('Rien à encaisser pour cette sélection.');
    }
    $split = Ledger::allocate($people, $amount, $entryIds);
    $allocations = $split['allocations'];
    if ($kind === 'group' && $split['unallocatedCents'] > 0) {
        throw new InvalidArgumentException('Le montant dépasse ce que doivent ces archers (' . grf_money($owed) . ').');
    }
    if ($kind === 'person' && $split['unallocatedCents'] > 0) {
        $allocations[] = ['person' => $people[0]['key'], 'amountCents' => $split['unallocatedCents']];
    }
    $method = in_array($method, Ledger::PAYMENT_METHODS, true) ? $method : 'other';
    $payment = [
        'id' => grf_record_id(),
        'at' => gmdate('Y-m-d\TH:i:s\Z'),
        'amountCents' => $amount,
        'method' => $method,
        'reference' => mb_substr(trim($reference), 0, 80),
        'note' => '',
        'payer' => $payer,
        'allocations' => $allocations,
        'source' => 'ianseo-greffe',
        'by' => grf_user(),
    ];
    if ($method === 'other' && trim($methodLabel) !== '') {
        $payment['methodLabel'] = mb_substr(trim($methodLabel), 0, 40);
    }
    grf_store_payment($tid, $bundle, $payment);
    if (!empty($bundle['config']['checkInOnPayment'])) {
        grf_checkin_paid($tid, $allocations);
    }
    return $payment;
}

/** "Encaisser = présent": welcomes the archers a payment reached, unless a required document is missing. */
function grf_checkin_paid(int $tid, array $allocations): void
{
    $bundle = grf_bundle($tid);
    $ledger = Ledger::build($bundle);
    $byKey = array_column($ledger['people'], null, 'key');
    $requireDocs = !empty($bundle['config']['requireDocuments']);
    foreach (array_unique(array_map(fn($a) => (string)$a['person'], $allocations)) as $key) {
        $person = $byKey[$key] ?? null;
        if (!$person || $person['checkedIn'] || ($requireDocs && !$person['documentsOk'])) {
            continue;
        }
        $record = grf_person_record($bundle, $key);
        $record['checkedInAt'] = gmdate('Y-m-d\TH:i:s\Z');
        grf_put($tid, 'p.' . $key, (object)$record);
        grf_acc($tid, 1, $person['entryIds'], []);
    }
}

function grf_cancel_payment(int $tid, string $id): void
{
    $bundle = grf_bundle($tid);
    foreach ($bundle['payments'] as $payment) {
        if (($payment['id'] ?? '') === $id) {
            if (empty($payment['cancelledAt'])) {
                $payment['cancelledAt'] = gmdate('Y-m-d\TH:i:s\Z');
                $payment['cancelledBy'] = grf_user();
                grf_store_payment($tid, $bundle, $payment);
            }
            return;
        }
    }
    throw new InvalidArgumentException('Paiement introuvable.');
}

function grf_person_record(array $bundle, string $key): array
{
    return is_array($bundle['persons'][$key] ?? null) ? $bundle['persons'][$key] : [];
}

/** Welcomed (or not): desk record + Ianseo accreditation mark on every départ. */
function grf_checkin(int $tid, string $key, bool $on): void
{
    $bundle = grf_bundle($tid);
    $person = grf_find_person(Ledger::build($bundle), $key);
    $record = grf_person_record($bundle, $person['key']);
    $record['checkedInAt'] = $on ? gmdate('Y-m-d\TH:i:s\Z') : '';
    grf_put($tid, 'p.' . $person['key'], (object)$record);
    grf_acc($tid, 1, $on ? $person['entryIds'] : [], $on ? [] : $person['entryIds']);
}

function grf_document(int $tid, string $key, string $doc, bool $on): void
{
    $doc = preg_replace('/[^A-Za-z0-9_.-]/', '', $doc);
    if ($doc === '') {
        throw new InvalidArgumentException('Pièce inconnue.');
    }
    $bundle = grf_bundle($tid);
    $person = grf_find_person(Ledger::build($bundle), $key);
    $record = grf_person_record($bundle, $person['key']);
    $record['documents'] = array_merge(is_array($record['documents'] ?? null) ? $record['documents'] : [], [$doc => $on]);
    grf_put($tid, 'p.' . $person['key'], (object)$record);
}

function grf_note(int $tid, string $key, string $note): void
{
    $bundle = grf_bundle($tid);
    $person = grf_find_person(Ledger::build($bundle), $key);
    $record = grf_person_record($bundle, $person['key']);
    $record['note'] = mb_substr(trim($note), 0, 500);
    grf_put($tid, 'p.' . $person['key'], (object)$record);
}

/** Exempt (Ianseo "free": Entries.EnPays = 0) for every départ of the person. */
function grf_exempt(int $tid, string $key, bool $on): void
{
    $person = grf_find_person(Ledger::build(grf_bundle($tid)), $key);
    foreach (grf_entry_ids($tid, $person['entryIds']) as $id) {
        safe_w_sql('UPDATE Entries SET EnPays=' . ($on ? 0 : 1) . " WHERE EnId=$id");
    }
}

/** Settings, validated; merged over the stored ones so keys this module doesn't know survive. */
function grf_save_config(int $tid, array $in): array
{
    $current = grf_bundle($tid)['config'];
    $list = fn($v) => array_values(array_filter(array_map(fn($s) => mb_substr(strtoupper(trim((string)$s)), 0, 12), is_array($v) ? $v : explode(',', (string)$v)), 'strlen'));
    $tariffs = [];
    $classes = null;
    foreach (is_array($in['tariffs'] ?? null) ? $in['tariffs'] : [] as $t) {
        $ranks = array_values(array_map(fn($c) => max(0, (int)round((float)$c)), is_array($t['ranks'] ?? null) ? $t['ranks'] : []));
        $label = mb_substr(trim((string)($t['label'] ?? '')), 0, 40);
        if ($label === '' || !$ranks) {
            throw new InvalidArgumentException('Chaque tarif a besoin d’un nom et d’au moins un prix.');
        }
        $tariff = [
            'id' => preg_replace('/[^A-Za-z0-9_-]/', '', (string)($t['id'] ?? '')) ?: grf_record_id(),
            'label' => $label,
            'divisions' => $list($t['divisions'] ?? []),
            'classes' => $list($t['classes'] ?? []),
            'ageClasses' => $list($t['ageClasses'] ?? []),
            'ranks' => array_slice($ranks, 0, 10),
        ];
        // Bounds on the classes' start age (ClAgeFrom): the class list is recomputed here, from
        // Ianseo, and stored as plain codes so Compet+ and Quiver+ price exactly the same.
        $age = fn($v) => ($v === null || $v === '' || !is_numeric($v)) ? null : max(0, min(127, (int)$v));
        $min = $age($t['ageMin'] ?? null);
        $max = $age($t['ageMax'] ?? null);
        if ($min !== null || $max !== null) {
            $classes ??= grf_classes($tid);
            $lo = $min ?? 0;
            $hi = $max ?? 127;
            $tariff['ageMin'] = $min;
            $tariff['ageMax'] = $max;
            $tariff['classes'] = array_values(array_map(fn($c) => $c['id'], array_filter($classes, fn($c) => $c['from'] >= $lo && $c['from'] <= $hi)));
            // No class in range: an empty list would mean "everyone" to the ledger. A code no
            // Ianseo class can have keeps the tariff out of the way until a class fits.
            if (!$tariff['classes']) {
                $tariff['classes'] = [GRF_NO_CLASS];
            }
        }
        $tariffs[] = $tariff;
    }
    // Overlapping tariffs (Adulte 19–127 and Senior 3 60–127): the shared ledger takes the first
    // one in the list among equally specific tariffs, so store the narrowest first (fewest classes;
    // a tariff without classes covers everyone and goes last). usort is stable since PHP 8.
    usort($tariffs, fn($a, $b) => ($a['classes'] ? count($a['classes']) : PHP_INT_MAX) <=> ($b['classes'] ? count($b['classes']) : PHP_INT_MAX));
    $documents = [];
    foreach (is_array($in['documents'] ?? null) ? $in['documents'] : [] as $d) {
        $label = mb_substr(trim((string)($d['label'] ?? '')), 0, 40);
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($d['id'] ?? '')) ?: grf_record_id();
        if ($label === '' && !isset(GRF_DOCUMENT_LABELS[$id])) {
            continue;
        }
        $documents[] = ['id' => $id, 'label' => $label, 'required' => !empty($d['required'])];
    }
    $org = is_array($in['organizer'] ?? null) ? $in['organizer'] : [];
    $config = array_merge($current, [
        'tariffs' => $tariffs,
        'documents' => $documents,
        'requireDocuments' => !empty($in['requireDocuments']),
        // Taking a payment also welcomes the archers it settles (module option; Compet+ ignores it).
        'checkInOnPayment' => !empty($in['checkInOnPayment']),
        'organizer' => [
            'name' => mb_substr(trim((string)($org['name'] ?? '')), 0, 120),
            'address' => mb_substr(trim((string)($org['address'] ?? '')), 0, 300),
            'legalId' => mb_substr(trim((string)($org['legalId'] ?? '')), 0, 60),
            'mention' => mb_substr(trim((string)($org['mention'] ?? '')), 0, 120),
        ],
        'invoicePrefix' => mb_substr(trim((string)($in['invoicePrefix'] ?? '')), 0, 20),
        // Set-up wizard done (or skipped): not shown again. Unknown to Compet+, which ignores it.
        'setupDone' => !empty($in['setupDone']) || !empty($current['setupDone']),
    ]);
    grf_put($tid, 'cfg', $config);
    return $config;
}

/**
 * Numbered invoice for a person or a club, same sequence (inv.seq, locked row) and same frozen
 * record as Compet+'s Greffe\Model::issueInvoice(), so numbers never collide between the tools.
 */
function grf_issue_invoice(int $tid, string $kind, string $key, string $payerName, string $payerAddress): array
{
    $bundle = grf_bundle($tid);
    $ledger = Ledger::build($bundle);
    $club = null;
    if ($kind === 'club') {
        $club = grf_find_club($ledger, $key);
        $byKey = array_column($ledger['people'], null, 'key');
        $people = array_map(fn($k) => $byKey[$k], $club['people']);
    } else {
        $people = [grf_find_person($ledger, $key)];
        $kind = 'person';
    }
    $lines = [];
    foreach ($people as $person) {
        foreach ($person['departures'] as $d) {
            if (!$d['priceCents']) {
                continue;
            }
            $lines[] = ['person' => $person['name'], 'code' => $person['code'], 'rank' => $d['rank'], 'session' => $d['session'], 'sessionLabel' => $d['sessionLabel'],
                'category' => trim($d['division'] . ' ' . $d['cls']), 'tariff' => $d['tariffLabel'], 'amountCents' => $d['priceCents']];
        }
    }
    if (!$lines) {
        throw new InvalidArgumentException('Rien à facturer : aucun départ payant.');
    }
    $total = array_sum(array_column($lines, 'amountCents'));
    $paid = array_sum(array_column($people, 'paidCents')) + (int)($club['creditCents'] ?? 0);
    $invoice = [
        'payer' => ['kind' => $kind, 'key' => $kind === 'club' ? $club['code'] : $people[0]['key'],
            'name' => mb_substr(trim($payerName), 0, 120) ?: ($club ? $club['name'] : $people[0]['name']), 'address' => mb_substr(trim($payerAddress), 0, 300)],
        'lines' => $lines,
        'totalCents' => $total,
        'paidCents' => min($paid, $total),
        'organizer' => $bundle['config']['organizer'] ?? (object)[],
        'tournament' => $bundle['tournament'],
        'issuedAt' => gmdate('Y-m-d\TH:i:s\Z'),
    ];
    $t = (int)$tid;
    $mod = StrSafe_DB(GRF_MODULE);
    // Ianseo reads and writes through two different connections: the locked read of the
    // counter must go through the write one (safe_w_sql), inside its transaction.
    safe_w_BeginTransaction();
    try {
        safe_w_sql("INSERT IGNORE INTO ModulesParameters (MpModule, MpParameter, MpTournament, MpValue) VALUES ($mod, 'inv.seq', $t, '0')");
        $rs = safe_w_sql("SELECT MpValue FROM ModulesParameters WHERE MpModule=$mod AND MpParameter='inv.seq' AND MpTournament=$t FOR UPDATE");
        $row = $rs ? safe_fetch($rs) : null;
        $seq = (int)($row->MpValue ?? 0) + 1;
        $prefix = (string)($bundle['config']['invoicePrefix'] ?? '');
        if ($prefix === '') {
            $prefix = ((string)($bundle['tournament']['code'] ?? '') ?: 'F') . '-';
        }
        $invoice['seq'] = $seq;
        $invoice['number'] = $prefix . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);
        grf_put($tid, 'inv.seq', (string)$seq);
        grf_put($tid, 'inv.' . $seq, $invoice);
        safe_w_Commit();
    } catch (Throwable $e) {
        safe_w_Rollback();
        throw $e;
    }
    return $invoice;
}

function grf_invoice(int $tid, int $seq): ?array
{
    $row = grf_rows('SELECT MpValue FROM ModulesParameters WHERE MpModule=' . StrSafe_DB(GRF_MODULE) . ' AND MpTournament=' . (int)$tid . ' AND MpParameter=' . StrSafe_DB('inv.' . $seq))[0] ?? null;
    $inv = $row ? json_decode((string)$row['MpValue'], true) : null;
    return is_array($inv) ? $inv : null;
}

function grf_money(int $cents): string
{
    return number_format($cents / 100, 2, ',', "\u{202F}") . "\u{00A0}€";
}
