<?php
/**
 * Contrôle des feuilles de marque — data access on Ianseo's own tables.
 *
 * Same queries as competplus-modules/api/ianseo/check-scorecard.service.php
 * (0.2.0), ported to Ianseo's safe_r_sql()/safe_w_sql(). The only data
 * written is Qualifications.QuConfirm, Ianseo's own validation bitmask:
 *   bit 0 (1)  = total validated, bit d (2^d) = distance d validated.
 * A scorecard is "fully checked" when bit 0 and every distance bit are set.
 */

if (!defined('CSC_DIR')) {
    exit;
}

function csc_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function csc_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = $row;
    }
    return $out;
}

function csc_context(int $tourId): ?array
{
    $rows = csc_rows("SELECT ToId, ToCode, ToName, ToNumDist, ToGolds, ToXNine FROM Tournament WHERE ToId=$tourId LIMIT 1");
    if (!$rows) {
        return null;
    }
    $t = $rows[0];
    $n = max(0, min(8, (int)$t->ToNumDist));
    // Distance names (e.g. "70m") live per category in TournamentDistances:
    // a name is shown only when every category shares it.
    $seen = [];
    foreach (csc_rows("SELECT * FROM TournamentDistances WHERE TdTournament=$tourId") as $td) {
        for ($d = 1; $d <= $n; $d++) {
            $col = 'Td' . $d;
            $v = isset($td->$col) ? trim((string)$td->$col) : '';
            if ($v !== '' && $v !== '-') {
                $seen[$d][$v] = true;
            }
        }
    }
    $names = [];
    foreach ($seen as $d => $values) {
        if (count($values) === 1) {
            $names[$d] = array_keys($values)[0];
        }
    }
    return [
        'id' => (int)$t->ToId,
        'name' => $t->ToName ?: $t->ToCode,
        'numDistances' => $n,
        'distanceNames' => (object)$names,
        'goldLabel' => trim((string)$t->ToGolds) ?: '10',
        'xnineLabel' => trim((string)$t->ToXNine) ?: '9',
        'fullMask' => (1 << ($n + 1)) - 1, // total + every distance
    ];
}

function csc_sessions(int $tourId): array
{
    return array_map(function ($r) {
        $name = trim((string)$r->SesName);
        return ['id' => (int)$r->SesOrder, 'label' => $name !== '' ? $name : 'Départ ' . (int)$r->SesOrder];
    }, csc_rows("SELECT SesOrder, SesName FROM Session WHERE SesTournament=$tourId AND SesType='Q' ORDER BY SesOrder"));
}

function csc_score_select(int $n): string
{
    $parts = [];
    for ($d = 1; $d <= $n; $d++) {
        foreach (['Score', 'Hits', 'Gold', 'Xnine', 'Arrowstring'] as $f) {
            $parts[] = "QuD{$d}{$f}";
        }
    }
    return $parts ? ', ' . implode(', ', $parts) : '';
}

function csc_decode_arrows(string $s): array
{
    if ($s === '' || !function_exists('DecodeFromString')) {
        return [];
    }
    $v = DecodeFromString(rtrim($s), false, true);
    return is_array($v) ? array_map('strval', $v) : [];
}

function csc_map_row($row, array $ctx, array $arrowsPerEnd): array
{
    $confirm = (int)$row->QuConfirm;
    $dist = [];
    for ($d = 1; $d <= $ctx['numDistances']; $d++) {
        $dist[] = [
            'index' => $d,
            'checked' => ($confirm & (1 << $d)) !== 0,
            'score' => (int)$row->{"QuD{$d}Score"},
            'hits' => (int)$row->{"QuD{$d}Hits"},
            'gold' => (int)$row->{"QuD{$d}Gold"},
            'xnine' => (int)$row->{"QuD{$d}Xnine"},
            'arrows' => csc_decode_arrows((string)$row->{"QuD{$d}Arrowstring"}),
            'arrowsPerEnd' => $arrowsPerEnd[$d] ?? 3,
        ];
    }
    return [
        'id' => (int)$row->EnId,
        'name' => trim(($row->EnName ?: '') . ' ' . ($row->EnFirstName ?: '')),
        'category' => trim(($row->EnClass ?: '') . ($row->EnDivision ?: '')),
        'club' => $row->CoName ?: ($row->CoCode ?: ''),
        'target' => ltrim((string)$row->Target, '0'),
        'total' => (int)$row->QuScore,
        'gold' => (int)$row->QuGold,
        'xnine' => (int)$row->QuXnine,
        'totalChecked' => ($confirm & 1) !== 0,
        'done' => ($confirm & $ctx['fullMask']) === $ctx['fullMask'],
        'distances' => $dist,
    ];
}

function csc_arrows_per_end(int $tourId, int $session): array
{
    $out = [];
    foreach (csc_rows("SELECT DiDistance, DiArrows FROM DistanceInformation WHERE DiTournament=$tourId AND DiSession=$session AND DiType='Q'") as $r) {
        if ((int)$r->DiArrows > 0) {
            $out[(int)$r->DiDistance] = (int)$r->DiArrows;
        }
    }
    return $out;
}

function csc_select_sql(int $tourId, array $ctx): string
{
    return "SELECT EnId, EnCode, EnName, EnFirstName, EnClass, EnDivision, CoCode, CoName,
            CONCAT(QuTarget, QuLetter) AS Target, QuSession,
            QuScore, QuGold, QuXnine, QuConfirm" . csc_score_select($ctx['numDistances']) . "
        FROM Entries
        INNER JOIN Qualifications ON QuId=EnId
        LEFT JOIN Countries ON CoId=EnCountry
        WHERE EnTournament=$tourId AND EnAthlete=1 AND EnStatus<=1";
}

function csc_list(int $tourId, int $session): array
{
    $ctx = csc_context($tourId);
    if (!$ctx) {
        return [];
    }
    $ape = csc_arrows_per_end($tourId, $session);
    $rows = csc_rows(csc_select_sql($tourId, $ctx) . " AND QuSession=$session ORDER BY QuTarget, QuLetter, EnName, EnFirstName");
    return array_map(function ($r) use ($ctx, $ape) { return csc_map_row($r, $ctx, $ape); }, $rows);
}

function csc_get(int $tourId, int $id): array
{
    $ctx = csc_context($tourId);
    $rows = csc_rows(csc_select_sql($tourId, $ctx) . " AND EnId=$id LIMIT 1");
    if (!$rows) {
        throw new RuntimeException('Archer introuvable dans cette compétition.');
    }
    return csc_map_row($rows[0], $ctx, csc_arrows_per_end($tourId, (int)$rows[0]->QuSession));
}

/**
 * $part: 'all' (whole scorecard), 'total' (bit 0) or a distance number.
 */
function csc_set(int $tourId, int $id, string $part, bool $checked): array
{
    $ctx = csc_context($tourId);
    if (!$ctx || $id <= 0) {
        throw new RuntimeException('Feuille introuvable.');
    }
    if ($part === 'all') {
        $mask = $ctx['fullMask'];
    } elseif ($part === 'total') {
        $mask = 1;
    } else {
        $d = (int)$part;
        if ($d < 1 || $d > $ctx['numDistances']) {
            throw new RuntimeException('Distance inconnue.');
        }
        $mask = 1 << $d;
    }
    csc_get($tourId, $id); // ensures the archer belongs to this competition
    $sql = $checked
        ? "UPDATE Qualifications SET QuConfirm = QuConfirm | $mask WHERE QuId=$id"
        : "UPDATE Qualifications SET QuConfirm = QuConfirm & ~$mask WHERE QuId=$id";
    safe_w_sql($sql);
    // Checking distance by distance: once every distance is checked, the
    // total is checked too (the scorecard is complete); unchecking a
    // distance unchecks the total.
    if ($part !== 'all' && $part !== 'total') {
        $distMask = $ctx['fullMask'] & ~1;
        safe_w_sql($checked
            ? "UPDATE Qualifications SET QuConfirm = QuConfirm | 1 WHERE QuId=$id AND (QuConfirm & $distMask) = $distMask"
            : "UPDATE Qualifications SET QuConfirm = QuConfirm & ~1 WHERE QuId=$id");
    }
    return csc_get($tourId, $id);
}

function csc_csrf_token(): string
{
    if (empty($_SESSION['csc_csrf'])) {
        $_SESSION['csc_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['csc_csrf'];
}
