<?php
/**
 * Records — additions of the standalone module (not in the 0.3.0 service).
 */

if (!defined('REC_DIR')) {
    exit;
}

function rec_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

/** Deletes one record of the permanent catalog, identified like Ianseo does. */
function rec_delete_record(array $r): array
{
    $code = rec_clean_code($r['recordCode'] ?? '', 20);
    $category = rec_clean_code($r['category'] ?? '', 10);
    if ($code === '' || $category === '') {
        throw new InvalidArgumentException('Record introuvable.');
    }
    rec_w('delete from RecTournament where RtTournament=0'
        . ' and RtRecCode=' . rec_s($code)
        . ' and RtRecCategory=' . rec_s($category)
        . ' and RtRecTeam=' . (!empty($r['isTeam']) ? 1 : 0)
        . ' and RtRecPara=' . rec_s((string)(!empty($r['isPara']) ? 1 : 0))
        . ' and RtRecDouble=' . (!empty($r['isMixed']) ? 1 : 0)
        . ' and RtRecPhase=' . max(0, (int)($r['phase'] ?? 1))
        . ' and RtRecSubphase=' . max(0, (int)($r['subphase'] ?? 0))
        . ' and RtRecMeters=' . max(0, (int)($r['meters'] ?? 0))
        . ' and RtRecDistance=' . rec_s(rec_clean_text($r['recordLabel'] ?? '', 50)));
    return ['ok' => true];
}

/**
 * Broken records of a competition, with everything a person needs to read
 * them: list name, category, new score and previous record.
 */
function rec_broken_detailed(int $tourId): array
{
    return array_map(function ($r) { return (array)$r; }, rec_all("select
            rb.RecBroRecCode areaCode, coalesce(ra.ReArName, rb.RecBroRecCode) areaName,
            rb.RecBroRecCategory category, coalesce(rt.RtRecCategoryName, rb.RecBroRecCategory) categoryName,
            rt.RtRecDistance recordLabel, rt.RtRecTotal previousTotal, rt.RtRecXNine previousXNine,
            q.QuScore newTotal, q.QuXnine newXNine, e.EnFirstName firstName, e.EnName lastName, co.CoName club,
            rb.RecBroRecDate brokenAt
        from RecBroken rb
        left join RecTournament rt on rt.RtTournament=rb.RecBroTournament and rt.RtRecCode=rb.RecBroRecCode
            and rt.RtRecCategory=rb.RecBroRecCategory and rt.RtRecTeam=rb.RecBroRecTeam and rt.RtRecPara=rb.RecBroRecPara
            and rt.RtRecPhase=rb.RecBroRecPhase and rt.RtRecSubphase=rb.RecBroRecSubPhase and rt.RtRecDouble=rb.RecBroRecDouble
            and rt.RtRecMeters=rb.RecBroRecMeters
        left join RecAreas ra on ra.ReArCode=rb.RecBroRecCode
        left join Entries e on e.EnId=rb.RecBroAthlete
        left join Qualifications q on q.QuId=rb.RecBroAthlete
        left join Countries co on co.CoId=e.EnCountry and co.CoTournament=e.EnTournament
        where rb.RecBroTournament={$tourId}
        order by q.QuScore desc"));
}

/** Creates a record list if it does not exist yet; never renames one. */
function rec_ensure_area(string $code, string $name): void
{
    if (!rec_one('select ReArCode from RecAreas where ReArCode=' . rec_s($code))) {
        rec_upsert_record_area($code, $name !== '' ? $name : $code);
    }
}

function rec_csrf_token(): string
{
    if (empty($_SESSION['rec_csrf'])) {
        $_SESSION['rec_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['rec_csrf'];
}
