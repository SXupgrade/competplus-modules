<?php
/**
 * Records — data access on Ianseo's own native records tables (RecAreas,
 * TourRecords, RecTournament, RecBroken), also read by Ianseo's ORIS reports
 * OrisStatRecStanding.php / OrisStatRecBroken.php.
 *
 * GENERATED from competplus-modules/api/ianseo/records.service.php (0.3.0):
 * same SQL, same RtRecExtra serialize() format; only the database helpers
 * changed to Ianseo's own safe_r_sql()/safe_w_sql()/StrSafe_DB(), and one fix
 * (an import no longer renames an existing list). Additions
 * for the standalone module live in lib/records-extra.php.
 *
 * Vocabulary: a "record area" (RecAreas) is shown to users as a "liste de
 * records"; RtTournament = 0 is the permanent catalog, RtTournament = <id>
 * is the snapshot used by one competition.
 */

if (!defined('REC_DIR')) {
    exit;
}

function rec_all(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = $row;
    }
    return $out;
}

function rec_one(string $sql)
{
    $rows = rec_all($sql);
    return $rows ? $rows[0] : null;
}

function rec_w(string $sql): void
{
    safe_w_sql($sql);
}

function rec_s($value): string
{
    return StrSafe_DB((string)$value);
}


function rec_get_dashboard($tourId) {
    return array(
        'tournament' => rec_get_tournament($tourId),
        'areas' => rec_get_areas($tourId),
        'monitoredRecords' => rec_get_monitored_records($tourId),
        'recordCodes' => rec_get_global_record_codes(),
        'globalRecords' => rec_get_records(0),
        'records' => rec_get_records($tourId),
        'brokenRecords' => rec_get_broken_records($tourId),
        'warnings' => rec_get_warnings($tourId)
    );
}

function rec_save_monitored_record($tourId, array $payload) {
    $areaCode = rec_clean_code($payload['areaCode'] ?? 'FFTA', 20);
    $areaName = rec_clean_text($payload['areaName'] ?? $areaCode, 50);
    $team = !empty($payload['team']) ? 1 : 0;
    $para = !empty($payload['para']) ? 1 : 0;
    $headerCode = rec_clean_text($payload['headerCode'] ?? '', 2);
    $header = rec_clean_text($payload['header'] ?? $areaName, 25);
    $color = rec_clean_color($payload['color'] ?? '000000');

    rec_upsert_record_area($areaCode, $areaName);

    rec_w("insert into TourRecords set
        TrTournament={$tourId},
        TrRecCode=" . rec_s($areaCode) . ",
        TrRecTeam={$team},
        TrRecPara={$para},
        TrHeaderCode=" . rec_s($headerCode) . ",
        TrHeader=" . rec_s($header) . ",
        TrColor=" . rec_s($color) . ",
        TrFlags='',
        TrFontFile='',
        TrDownload=now(),
        TrUpdated=now()
        on duplicate key update
        TrHeaderCode=values(TrHeaderCode),
        TrHeader=values(TrHeader),
        TrColor=values(TrColor),
        TrFlags=values(TrFlags),
        TrFontFile=values(TrFontFile),
        TrUpdated=now()");

    return array('ok' => true);
}

function rec_save_record($tourId, array $payload) {
    $target = $payload['targetTournament'] ?? 0;
    $recordsTourId = ($target === 'current') ? $tourId : (int) $target;
    if ($recordsTourId < 0) $recordsTourId = 0;

    $original = isset($payload['original']) && is_array($payload['original']) ? $payload['original'] : array();
    $record = isset($payload['record']) && is_array($payload['record']) ? $payload['record'] : array();
    if (empty($record)) {
        throw new RuntimeException('Missing record payload.');
    }

    $originalCode = rec_clean_code($original['recordCode'] ?? ($original['areaCode'] ?? ''), 20);
    $originalCategory = rec_clean_code($original['category'] ?? '', 10);
    $originalTeam = !empty($original['isTeam'] ?? ($original['team'] ?? 0)) ? 1 : 0;
    $originalPara = !empty($original['isPara'] ?? ($original['para'] ?? 0)) ? 1 : 0;
    $originalDouble = !empty($original['isMixed'] ?? ($original['isDouble'] ?? 0)) ? 1 : 0;
    $originalPhase = max(0, (int) ($original['phase'] ?? 1));
    $originalSubphase = max(0, (int) ($original['subphase'] ?? 0));
    $originalMeters = max(0, (int) ($original['meters'] ?? 0));
    $originalDistance = rec_clean_text($original['recordLabel'] ?? ($original['distance'] ?? ''), 50);

    if ($originalCode !== '' && $originalCategory !== '') {
        rec_w("delete from RecTournament
            where RtTournament={$recordsTourId}
              and RtRecCode=" . rec_s($originalCode) . "
              and RtRecCategory=" . rec_s($originalCategory) . "
              and RtRecTeam={$originalTeam}
              and RtRecPara=" . rec_s((string) $originalPara) . "
              and RtRecDouble={$originalDouble}
              and RtRecPhase={$originalPhase}
              and RtRecSubphase={$originalSubphase}
              and RtRecMeters={$originalMeters}
              and RtRecDistance=" . rec_s($originalDistance));
    }

    return rec_import_records(array(
        'targetTournament' => $recordsTourId,
        'rows' => array($record)
    ));
}

function rec_import_records(array $payload) {
    $tourId = isset($payload['targetTournament']) ? (int) $payload['targetTournament'] : 0;
    if ($tourId < 0) $tourId = 0;
    $defaultAreaCode = rec_clean_code($payload['areaCode'] ?? '', 20);
    $defaultTeam = !empty($payload['team']) ? 1 : 0;
    $defaultPara = !empty($payload['para']) ? 1 : 0;
    $rows = isset($payload['rows']) && is_array($payload['rows']) ? $payload['rows'] : array();
    $count = 0;

    if (empty($rows)) {
        return array('imported' => 0);
    }

    foreach ($rows as $row) {
        if (!is_array($row)) continue;

        $areaCode = rec_clean_code($row['recordCode'] ?? ($row['areaCode'] ?? $defaultAreaCode), 20);
        $category = rec_clean_code($row['category'] ?? '', 8);
        $distance = rec_clean_text($row['distance'] ?? ($row['recordLabel'] ?? ''), 50);
        $total = max(0, (int) ($row['total'] ?? 0));
        if ($areaCode === '' || $category === '' || $distance === '' || $total <= 0) continue;

        $team = array_key_exists('team', $row) ? (!empty($row['team']) ? 1 : 0) : $defaultTeam;
        $para = array_key_exists('para', $row) ? (!empty($row['para']) ? 1 : 0) : $defaultPara;
        $division = rec_clean_code($row['division'] ?? rec_infer_division_from_category($category), 2);
        $categoryName = rec_clean_text($row['categoryName'] ?? $category, 50);
        $localCategory = rec_clean_code($row['localCategory'] ?? $category, 4);
        $equivalents = rec_clean_text($row['equivalents'] ?? $category, 25);
        $localEquivalents = rec_clean_text($row['localEquivalents'] ?? $localCategory, 25);
        $xNine = max(0, (int) ($row['xNine'] ?? 0));
        $date = rec_clean_date($row['date'] ?? '0000-00-00');
        $phase = max(0, (int) ($row['phase'] ?? 1));
        $subphase = max(0, (int) ($row['subphase'] ?? 0));
        $double = !empty($row['double']) ? 1 : 0;
        $meters = max(0, (int) ($row['meters'] ?? 0));
        $maxScore = max(0, (int) ($row['maxScore'] ?? 0));
        $components = max(1, (int) ($row['components'] ?? 1));
        $targetCode = rec_clean_text($row['targetCode'] ?? '', 5);
        $target = rec_clean_text($row['target'] ?? '', 5);
        $noc = rec_clean_text($row['noc'] ?? 'FRA', 20);
        $place = rec_clean_text($row['place'] ?? '', 120);
        $eventNoc = rec_clean_text($place !== '' ? $place : ($row['eventNoc'] ?? ''), 60);
        $archer = rec_clean_text($row['archer'] ?? ($row['holderName'] ?? ''), 120);
        $extra = rec_normalize_record_extra($row['extra'] ?? '', $noc, $eventNoc, $archer, $place);

        // Standalone fix: never rename an existing list here (0.3.0 renamed it
        // to its code on every save); a new list takes the given name only
        // for the list being imported into.
        rec_ensure_area($areaCode, ($areaCode === $defaultAreaCode && !empty($payload['areaName'])) ? $payload['areaName'] : $areaCode);

        rec_w("insert into RecTournament set
            RtTournament={$tourId},
            RtRecCode=" . rec_s($areaCode) . ",
            RtRecTeam={$team},
            RtRecPara={$para},
            RtRecCategory=" . rec_s($category) . ",
            RtRecLocalCategory=" . rec_s($localCategory) . ",
            RtRecCategoryName=" . rec_s($categoryName) . ",
            RtRecCatEquivalents=" . rec_s($equivalents) . ",
            RtRecLocalEquivalents=" . rec_s($localEquivalents) . ",
            RtRecDivision=" . rec_s($division) . ",
            RtRecDistance=" . rec_s($distance) . ",
            RtRecTotal={$total},
            RtRecXNine={$xNine},
            RtRecDate=" . rec_s($date) . ",
            RtRecExtra=" . rec_s($extra) . ",
            RtRecLastUpdated=now(),
            RtRecPhase={$phase},
            RtRecSubphase={$subphase},
            RtRecDouble={$double},
            RtRecTargetCode=" . rec_s($targetCode) . ",
            RtRecComponents={$components},
            RtRecTarget=" . rec_s($target) . ",
            RtRecMeters={$meters},
            RtRecMaxScore={$maxScore}
            on duplicate key update
            RtRecCategoryName=values(RtRecCategoryName),
            RtRecLocalCategory=values(RtRecLocalCategory),
            RtRecCatEquivalents=values(RtRecCatEquivalents),
            RtRecLocalEquivalents=values(RtRecLocalEquivalents),
            RtRecDivision=values(RtRecDivision),
            RtRecDistance=values(RtRecDistance),
            RtRecTotal=values(RtRecTotal),
            RtRecXNine=values(RtRecXNine),
            RtRecDate=values(RtRecDate),
            RtRecExtra=values(RtRecExtra),
            RtRecLastUpdated=now(),
            RtRecTargetCode=values(RtRecTargetCode),
            RtRecComponents=values(RtRecComponents),
            RtRecTarget=values(RtRecTarget),
            RtRecMaxScore=values(RtRecMaxScore)");
        $count++;
    }

    return array('imported' => $count);
}

function rec_ensure_tournament_event_record_categories($tourId) {
    // ORIS standing records groups by Events.EvRecCategory. Some tournaments keep it empty,
    // which collapses every matching standing record into one or two grouped rows.
    // When activating records, make the default explicit without overwriting custom mappings.
    rec_w("update Events
        set EvRecCategory=EvCode
        where EvTournament={$tourId}
          and (EvRecCategory is null or EvRecCategory='')");
}

function rec_activate_tournament_records($tourId, array $payload) {
    rec_ensure_tournament_event_record_categories($tourId);
    $codes = rec_clean_code_list($payload['recordCodes'] ?? array());
    $team = isset($payload['team']) ? (int) !empty($payload['team']) : null;
    $para = isset($payload['para']) ? (int) !empty($payload['para']) : null;

    if (empty($codes)) {
        return array('activatedCodes' => array(), 'copiedRecords' => 0);
    }

    $where = rec_build_record_code_where($codes, 'RtRecCode');
    if ($team !== null) $where .= " and RtRecTeam={$team}";
    if ($para !== null) $where .= " and RtRecPara={$para}";

    rec_w("delete from RecTournament where RtTournament={$tourId} and {$where}");

    rec_w("insert into RecTournament (
            RtTournament,
            RtRecCode,
            RtRecTeam,
            RtRecPara,
            RtRecCategory,
            RtRecLocalCategory,
            RtRecCategoryName,
            RtRecCatEquivalents,
            RtRecLocalEquivalents,
            RtRecDivision,
            RtRecDistance,
            RtRecTotal,
            RtRecXNine,
            RtRecDate,
            RtRecExtra,
            RtRecLastUpdated,
            RtRecPhase,
            RtRecSubphase,
            RtRecDouble,
            RtRecTargetCode,
            RtRecComponents,
            RtRecTarget,
            RtRecMeters,
            RtRecMaxScore
        )
        select
            {$tourId},
            RtRecCode,
            RtRecTeam,
            RtRecPara,
            RtRecCategory,
            RtRecLocalCategory,
            RtRecCategoryName,
            RtRecCatEquivalents,
            RtRecLocalEquivalents,
            RtRecDivision,
            RtRecDistance,
            RtRecTotal,
            RtRecXNine,
            RtRecDate,
            RtRecExtra,
            now(),
            RtRecPhase,
            RtRecSubphase,
            RtRecDouble,
            RtRecTargetCode,
            RtRecComponents,
            RtRecTarget,
            RtRecMeters,
            RtRecMaxScore
        from RecTournament
        where RtTournament=0 and {$where}");

    $rows = rec_all(("select distinct RtRecCode, RtRecTeam, RtRecPara from RecTournament where RtTournament={$tourId} and {$where}"));
    foreach ($rows as $row) {
        $code = rec_clean_code($row->RtRecCode, 20);
        $area = rec_one(("select ReArName from RecAreas where ReArCode=" . rec_s($code)));
        $name = $area ? $area->ReArName : $code;
        $headerCode = rec_clean_text($payload['headerCode'] ?? substr($code, 0, 2), 2);
        $header = rec_clean_text($payload['header'] ?? $name, 25);
        $color = rec_clean_color($payload['color'] ?? '000000');

        rec_w("insert into TourRecords set
            TrTournament={$tourId},
            TrRecCode=" . rec_s($code) . ",
            TrRecTeam=" . (int) $row->RtRecTeam . ",
            TrRecPara=" . (int) $row->RtRecPara . ",
            TrHeaderCode=" . rec_s($headerCode) . ",
            TrHeader=" . rec_s($header) . ",
            TrColor=" . rec_s($color) . ",
            TrFlags='',
            TrFontFile='',
            TrDownload=now(),
            TrUpdated=now()
            on duplicate key update
            TrHeaderCode=values(TrHeaderCode),
            TrHeader=values(TrHeader),
            TrColor=values(TrColor),
            TrFlags=values(TrFlags),
            TrFontFile=values(TrFontFile),
            TrUpdated=now()");
    }

    $summary = rec_one(("select count(*) as copiedRecords from RecTournament where RtTournament={$tourId} and {$where}"));
    return array(
        'activatedCodes' => $codes,
        'copiedRecords' => $summary ? (int) $summary->copiedRecords : 0
    );
}

function rec_save_record_area(array $payload) {
    $areaCode = rec_clean_code($payload['areaCode'] ?? '', 20);
    $areaName = rec_clean_text($payload['areaName'] ?? $areaCode, 50);
    if ($areaCode === '') {
        throw new InvalidArgumentException('Record area code is required.');
    }
    rec_upsert_record_area($areaCode, $areaName !== '' ? $areaName : $areaCode);
    return array('ok' => true);
}

function rec_delete_record_area($tourId, array $payload) {
    $areaCode = rec_clean_code($payload['areaCode'] ?? '', 20);
    if ($areaCode === '') {
        throw new InvalidArgumentException('Record area code is required.');
    }
    $codeSql = rec_s($areaCode);
    rec_w("delete from RecBroken where RecBroTournament={$tourId} and RecBroRecCode={$codeSql}");
    rec_w("delete from TourRecords where TrRecCode={$codeSql}");
    rec_w("delete from RecTournament where RtRecCode={$codeSql}");
    rec_w("delete from RecAreas where ReArCode={$codeSql}");
    return array('ok' => true);
}

function rec_sync_tournament_record_areas($tourId, array $payload) {
    rec_ensure_tournament_event_record_categories($tourId);
    $selectedCodes = rec_clean_code_list($payload['areaCodes'] ?? array());
    $selectedWhere = empty($selectedCodes) ? '' : rec_build_record_code_where($selectedCodes, 'RtRecCode');

    if (empty($selectedCodes)) {
        rec_w("delete from RecBroken where RecBroTournament={$tourId}");
        rec_w("delete from RecTournament where RtTournament={$tourId}");
        rec_w("delete from TourRecords where TrTournament={$tourId}");
        return array('selectedCodes' => array(), 'copiedRecords' => 0, 'removedRecords' => 'all');
    }

    $codeList = implode(',', array_map(function ($code) { return rec_s($code); }, $selectedCodes));
    rec_w("delete from RecBroken where RecBroTournament={$tourId} and RecBroRecCode not in ({$codeList})");
    rec_w("delete from RecTournament where RtTournament={$tourId} and RtRecCode not in ({$codeList})");
    rec_w("delete from TourRecords where TrTournament={$tourId} and TrRecCode not in ({$codeList})");

    rec_w("delete from RecTournament where RtTournament={$tourId} and {$selectedWhere}");

    rec_w("insert into RecTournament (
            RtTournament,
            RtRecCode,
            RtRecTeam,
            RtRecPara,
            RtRecCategory,
            RtRecLocalCategory,
            RtRecCategoryName,
            RtRecCatEquivalents,
            RtRecLocalEquivalents,
            RtRecDivision,
            RtRecDistance,
            RtRecTotal,
            RtRecXNine,
            RtRecDate,
            RtRecExtra,
            RtRecLastUpdated,
            RtRecPhase,
            RtRecSubphase,
            RtRecDouble,
            RtRecTargetCode,
            RtRecComponents,
            RtRecTarget,
            RtRecMeters,
            RtRecMaxScore
        )
        select
            {$tourId},
            RtRecCode,
            RtRecTeam,
            RtRecPara,
            RtRecCategory,
            RtRecLocalCategory,
            RtRecCategoryName,
            RtRecCatEquivalents,
            RtRecLocalEquivalents,
            RtRecDivision,
            RtRecDistance,
            RtRecTotal,
            RtRecXNine,
            RtRecDate,
            RtRecExtra,
            now(),
            RtRecPhase,
            RtRecSubphase,
            RtRecDouble,
            RtRecTargetCode,
            RtRecComponents,
            RtRecTarget,
            RtRecMeters,
            RtRecMaxScore
        from RecTournament
        where RtTournament=0 and {$selectedWhere}");

    $rows = rec_all(("select distinct RtRecCode, RtRecTeam, RtRecPara from RecTournament where RtTournament={$tourId} and {$selectedWhere}"));
    foreach ($rows as $row) {
        $code = rec_clean_code($row->RtRecCode, 20);
        $area = rec_one(("select ReArName from RecAreas where ReArCode=" . rec_s($code)));
        $name = $area ? $area->ReArName : $code;
        $headerCode = rec_clean_text(substr($code, 0, 2), 2);
        $header = rec_clean_text($name, 25);
        rec_w("insert into TourRecords set
            TrTournament={$tourId},
            TrRecCode=" . rec_s($code) . ",
            TrRecTeam=" . (int) $row->RtRecTeam . ",
            TrRecPara=" . (int) $row->RtRecPara . ",
            TrHeaderCode=" . rec_s($headerCode) . ",
            TrHeader=" . rec_s($header) . ",
            TrColor='000000',
            TrFlags='',
            TrFontFile='',
            TrDownload=now(),
            TrUpdated=now()
            on duplicate key update
            TrHeaderCode=values(TrHeaderCode),
            TrHeader=values(TrHeader),
            TrUpdated=now()");
    }

    $summary = rec_one(("select count(*) as copiedRecords from RecTournament where RtTournament={$tourId} and {$selectedWhere}"));
    return array(
        'selectedCodes' => $selectedCodes,
        'copiedRecords' => $summary ? (int) $summary->copiedRecords : 0
    );
}

function rec_update_global_records_from_broken($tourId) {
    $rows = rec_all(("select
            rt.*,
            rb.RecBroAthlete,
            rb.RecBroRecDate,
            e.EnFirstName,
            e.EnName,
            q.QuScore,
            q.QuXNine,
            co.CoName
        from RecBroken rb
        inner join RecTournament rt
            on rt.RtTournament=rb.RecBroTournament
           and rt.RtRecCode=rb.RecBroRecCode
           and rt.RtRecCategory=rb.RecBroRecCategory
           and rt.RtRecPara=rb.RecBroRecPara
           and rt.RtRecTeam=rb.RecBroRecTeam
           and rt.RtRecPhase=rb.RecBroRecPhase
           and rt.RtRecSubphase=rb.RecBroRecSubPhase
           and rt.RtRecDouble=rb.RecBroRecDouble
           and rt.RtRecMeters=rb.RecBroRecMeters
        inner join Entries e on e.EnId=rb.RecBroAthlete
        inner join Qualifications q on q.QuId=e.EnId
        left join Countries co on co.CoTournament=e.EnTournament and co.CoId=e.EnCountry
        where rb.RecBroTournament={$tourId}
          and rb.RecBroRecTeam=0
          and rb.RecBroRecPhase=1
          and q.QuScore>rt.RtRecTotal
        order by rb.RecBroRecCode, rb.RecBroRecCategory"));

    $updated = 0;
    foreach ($rows as $row) {
        $score = (int) $row->QuScore;
        $xNine = (int) $row->QuXNine;
        $archer = trim(($row->EnFirstName ?? '') . ' ' . ($row->EnName ?? ''));
        $extra = rec_normalize_record_extra('', 'FRA', $row->CoName ?? 'France', $archer, '');
        $recordDate = date('Y-m-d', strtotime($row->RecBroRecDate ?: 'now'));

        rec_w("insert into RecTournament set
            RtTournament=0,
            RtRecCode=" . rec_s($row->RtRecCode) . ",
            RtRecTeam=" . (int) $row->RtRecTeam . ",
            RtRecPara=" . (int) $row->RtRecPara . ",
            RtRecCategory=" . rec_s($row->RtRecCategory) . ",
            RtRecLocalCategory=" . rec_s($row->RtRecLocalCategory) . ",
            RtRecCategoryName=" . rec_s($row->RtRecCategoryName) . ",
            RtRecCatEquivalents=" . rec_s($row->RtRecCatEquivalents) . ",
            RtRecLocalEquivalents=" . rec_s($row->RtRecLocalEquivalents) . ",
            RtRecDivision=" . rec_s($row->RtRecDivision) . ",
            RtRecDistance=" . rec_s($row->RtRecDistance) . ",
            RtRecTotal={$score},
            RtRecXNine={$xNine},
            RtRecDate=" . rec_s($recordDate) . ",
            RtRecExtra=" . rec_s($extra) . ",
            RtRecLastUpdated=now(),
            RtRecPhase=" . (int) $row->RtRecPhase . ",
            RtRecSubphase=" . (int) $row->RtRecSubphase . ",
            RtRecDouble=" . (int) $row->RtRecDouble . ",
            RtRecTargetCode=" . rec_s($row->RtRecTargetCode) . ",
            RtRecComponents=" . (int) $row->RtRecComponents . ",
            RtRecTarget=" . rec_s($row->RtRecTarget) . ",
            RtRecMeters=" . (int) $row->RtRecMeters . ",
            RtRecMaxScore=" . (int) $row->RtRecMaxScore . "
            on duplicate key update
            RtRecTotal=if(values(RtRecTotal)>RtRecTotal, values(RtRecTotal), RtRecTotal),
            RtRecXNine=if(values(RtRecTotal)>=RtRecTotal, values(RtRecXNine), RtRecXNine),
            RtRecDate=if(values(RtRecTotal)>=RtRecTotal, values(RtRecDate), RtRecDate),
            RtRecExtra=if(values(RtRecTotal)>=RtRecTotal, values(RtRecExtra), RtRecExtra),
            RtRecLastUpdated=now()");
        $updated++;
    }

    return array('updatedRecords' => $updated);
}

function rec_check_broken_records($tourId) {
    // MVP scope: individual qualification records only.
    // Ianseo ORIS broken-record reports read RecBroken and recompute the new score
    // by joining Qualifications, RecTournament and Entries. This function only creates
    // the RecBroken pointers expected by those reports.
    rec_w("delete rb from RecBroken rb
        inner join RecTournament rt
            on rt.RtTournament=rb.RecBroTournament
           and rt.RtRecCode=rb.RecBroRecCode
           and rt.RtRecCategory=rb.RecBroRecCategory
           and rt.RtRecPara=rb.RecBroRecPara
           and rt.RtRecTeam=rb.RecBroRecTeam
           and rt.RtRecPhase=rb.RecBroRecPhase
           and rt.RtRecSubphase=rb.RecBroRecSubPhase
           and rt.RtRecDouble=rb.RecBroRecDouble
           and rt.RtRecMeters=rb.RecBroRecMeters
        where rb.RecBroTournament={$tourId}
          and rb.RecBroRecTeam=0
          and rb.RecBroRecPhase=1");

    rec_w("insert ignore into RecBroken (
            RecBroTournament,
            RecBroAthlete,
            RecBroTeam,
            RecBroSubTeam,
            RecBroRecCode,
            RecBroRecCategory,
            RecBroRecPara,
            RecBroRecTeam,
            RecBroRecPhase,
            RecBroRecSubPhase,
            RecBroRecDouble,
            RecBroRecMeters,
            RecBroRecEvent,
            RecBroRecMatchno,
            RecBroRecDate
        )
        select
            rt.RtTournament,
            e.EnId,
            0,
            0,
            rt.RtRecCode,
            rt.RtRecCategory,
            rt.RtRecPara,
            rt.RtRecTeam,
            rt.RtRecPhase,
            rt.RtRecSubphase,
            rt.RtRecDouble,
            rt.RtRecMeters,
            rt.RtRecCategory,
            0,
            now()
        from RecTournament rt
        inner join Events ev
            on ev.EvTournament=rt.RtTournament
           and ev.EvCode=rt.RtRecCategory
           and ev.EvTeamEvent=rt.RtRecTeam
           and ev.EvMedals=1
        inner join EventClass ec
            on ec.EcTournament=ev.EvTournament
           and ec.EcCode=ev.EvCode
        inner join Entries e
            on e.EnTournament=rt.RtTournament
           and e.EnClass=ec.EcClass
           and e.EnDivision=ec.EcDivision
        inner join Qualifications q
            on q.QuId=e.EnId
        where rt.RtTournament={$tourId}
          and rt.RtRecTeam=0
          and rt.RtRecPhase=1
          and rt.RtRecTotal>0
          and q.QuScore>0
          and (
                q.QuScore>rt.RtRecTotal
             or (q.QuScore=rt.RtRecTotal and q.QuXNine>rt.RtRecXNine)
          )");

    $summary = rec_one(("select count(*) as brokenCount from RecBroken where RecBroTournament={$tourId} and RecBroRecTeam=0 and RecBroRecPhase=1"));
    return array(
        'scope' => 'individual_qualification',
        'brokenCount' => $summary ? (int) $summary->brokenCount : 0
    );
}

function rec_get_tournament($tourId) {
    $row = rec_one(("select ToId id, ToCode code, ToName name, ToWhenFrom dateFrom, ToWhenTo dateTo from Tournament where ToId={$tourId}"));
    return $row ? (array) $row : null;
}

function rec_get_areas($tourId = 0) {
    return array_map(function ($row) { return (array) $row; }, rec_all(("select
            ra.ReArCode code,
            ra.ReArName name,
            ra.ReArBitLevel bitLevel,
            ra.ReArWaMaintenance waMaintenance,
            coalesce(globalRecords.recordsCount, 0) globalRecordsCount,
            coalesce(tournamentRecords.recordsCount, 0) tournamentRecordsCount
        from RecAreas ra
        left join (
            select RtRecCode, count(*) recordsCount
            from RecTournament
            where RtTournament=0
            group by RtRecCode
        ) globalRecords on globalRecords.RtRecCode=ra.ReArCode
        left join (
            select RtRecCode, count(*) recordsCount
            from RecTournament
            where RtTournament={$tourId}
            group by RtRecCode
        ) tournamentRecords on tournamentRecords.RtRecCode=ra.ReArCode
        order by ra.ReArName, ra.ReArCode")));
}

function rec_get_global_record_codes() {
    return array_map(function ($row) { return (array) $row; }, rec_all(("select RtRecCode areaCode, ReArName areaName, RtRecTeam team, RtRecPara para, count(*) recordsCount, max(RtRecLastUpdated) updatedAt from RecTournament left join RecAreas on ReArCode=RtRecCode where RtTournament=0 group by RtRecCode, ReArName, RtRecTeam, RtRecPara order by RtRecCode, RtRecTeam, RtRecPara")));
}

function rec_upsert_record_area($areaCode, $areaName) {
    rec_w("insert into RecAreas set
        ReArCode=" . rec_s($areaCode) . ",
        ReArName=" . rec_s(rec_clean_text($areaName, 50)) . ",
        ReArBitLevel=1,
        ReArMaCode='',
        ReArWaMaintenance=0,
        ReArOdfCode='',
        ReArOdfHeader='',
        ReArOdfParaCode='',
        ReArOdfParaHeader=''
        on duplicate key update
        ReArName=values(ReArName),
        ReArBitLevel=values(ReArBitLevel),
        ReArMaCode=values(ReArMaCode),
        ReArWaMaintenance=values(ReArWaMaintenance),
        ReArOdfCode=values(ReArOdfCode),
        ReArOdfHeader=values(ReArOdfHeader),
        ReArOdfParaCode=values(ReArOdfParaCode),
        ReArOdfParaHeader=values(ReArOdfParaHeader)");
}

function rec_get_monitored_records($tourId) {
    return array_map(function ($row) { return (array) $row; }, rec_all(("select TrTournament tournamentId, TrRecCode areaCode, ReArName areaName, TrRecTeam team, TrRecPara para, TrHeaderCode headerCode, TrHeader header, TrColor color, TrUpdated updatedAt from TourRecords left join RecAreas on ReArCode=TrRecCode where TrTournament={$tourId} order by TrRecTeam, TrRecPara, TrRecCode")));
}

function rec_get_records($tourId) {
    $rows = rec_all(("select
            RtRecCode areaCode,
            RtRecCode recordCode,
            RtRecTeam team,
            RtRecTeam isTeam,
            RtRecPara para,
            RtRecPara isPara,
            RtRecCategory category,
            RtRecCategoryName categoryName,
            RtRecDivision division,
            RtRecDistance distance,
            RtRecDistance recordLabel,
            RtRecTotal total,
            RtRecXNine xNine,
            RtRecXNine tieBreaker,
            RtRecDate recordDate,
            RtRecDate date,
            RtRecPhase phase,
            RtRecSubphase subphase,
            RtRecDouble isDouble,
            RtRecDouble isMixed,
            RtRecMeters meters,
            RtRecMaxScore maxScore,
            RtRecExtra extra,
            RtRecLastUpdated updatedAt
        from RecTournament
        where RtTournament={$tourId}
        order by RtRecCode, RtRecTeam, RtRecPara, RtRecCategory, RtRecPhase, RtRecSubphase, RtRecMeters"));

    return array_map(function ($row) {
        $record = (array) $row;
        $holder = rec_extract_record_extra($row->extra ?? '');
        $record['holderName'] = $holder['holderName'];
        $record['holderClubOrCountry'] = $holder['holderClubOrCountry'];
        $record['place'] = $holder['place'];
        $record['source'] = '';
        unset($record['extra']);
        return $record;
    }, $rows);
}

function rec_get_broken_records($tourId) {
    return array_map(function ($row) { return (array) $row; }, rec_all(("select RecBroRecCode areaCode, RecBroAthlete athleteId, RecBroTeam teamId, RecBroRecCategory category, RecBroRecTeam team, RecBroRecPara para, RecBroRecEvent eventCode, RecBroRecDate brokenAt, RtRecTotal previousTotal, RtRecXNine previousXNine, EnFirstName firstName, EnName lastName, CoName countryName from RecBroken left join RecTournament on RtTournament=RecBroTournament and RtRecCode=RecBroRecCode and RtRecCategory=RecBroRecCategory and RtRecTeam=RecBroRecTeam and RtRecPara=RecBroRecPara and RtRecPhase=RecBroRecPhase and RtRecSubphase=RecBroRecSubPhase and RtRecDouble=RecBroRecDouble and RtRecMeters=RecBroRecMeters left join Entries on EnId=RecBroAthlete left join Countries on CoId=EnCountry and CoTournament=EnTournament where RecBroTournament={$tourId} order by RecBroRecDate desc")));
}

function rec_get_warnings($tourId) {
    $warnings = array();
    $monitored = rec_one(("select count(*) as cnt from TourRecords where TrTournament={$tourId}"));
    if (!$monitored || (int) $monitored->cnt === 0) {
        $warnings[] = array('level' => 'warning', 'message' => 'No monitored record area is configured for this tournament.');
    }
    return $warnings;
}

function rec_clean_code_list($value) {
    if (is_string($value)) {
        $value = preg_split('/[,;\s]+/', $value);
    }
    if (!is_array($value)) return array();
    $out = array();
    foreach ($value as $code) {
        $clean = rec_clean_code($code, 20);
        if ($clean !== '' && !in_array($clean, $out, true)) $out[] = $clean;
    }
    return $out;
}

function rec_build_record_code_where(array $codes, $column) {
    $items = array_map(function ($code) { return rec_s($code); }, $codes);
    return $column . ' in (' . implode(',', $items) . ')';
}

function rec_clean_code($value, $max) {
    return substr(strtoupper(trim((string) $value)), 0, $max);
}

function rec_clean_text($value, $max) {
    return substr(trim((string) $value), 0, $max);
}

function rec_clean_date($value) {
    $value = trim((string) $value);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '0000-00-00';
}

function rec_clean_color($value) {
    $value = strtoupper(trim((string) $value));
    return preg_match('/^[0-9A-F]{6}$/', $value) ? $value : '000000';
}

function rec_infer_division_from_category($category) {
    $value = strtoupper(trim((string) $category));
    foreach (array('CL', 'CO', 'BB', 'AD', 'AC', 'AN', 'OL', 'CU', 'W1') as $division) {
        if (substr($value, -strlen($division)) === $division) return $division;
    }
    return '';
}

function rec_extract_record_extra($extra) {
    $out = array(
        'holderName' => '',
        'holderClubOrCountry' => '',
        'place' => ''
    );

    $raw = trim((string) $extra);
    if ($raw === '' || !preg_match('/^a:\d+:{/', $raw)) {
        return $out;
    }

    $decoded = @unserialize($raw, array('allowed_classes' => array('stdClass')));
    if (!is_array($decoded) || empty($decoded)) {
        return $out;
    }

    $holder = $decoded[0];
    if (is_object($holder)) {
        $out['holderClubOrCountry'] = (string) ($holder->NOC ?? '');
        $out['place'] = (string) ($holder->EventNOC ?? ($holder->Place ?? ''));
        $archers = $holder->Archers ?? array();
        if (is_array($archers) && !empty($archers)) {
            $first = $archers[0];
            if (is_array($first)) {
                $out['holderName'] = (string) ($first['Archer'] ?? '');
            } elseif (is_object($first)) {
                $out['holderName'] = (string) ($first->Archer ?? '');
            }
        }
    }

    return array_map('trim', $out);
}

function rec_normalize_record_extra($extra, $noc, $eventNoc, $archer, $place = '') {
    $raw = trim((string) $extra);
    if ($raw !== '' && preg_match('/^a:\d+:{/', $raw)) {
        return rec_clean_text($raw, 65535);
    }

    $holder = new stdClass();
    $holder->NOC = $noc !== '' ? $noc : 'FRA';
    $holder->EventNOC = $eventNoc !== '' ? $eventNoc : ($place !== '' ? $place : $holder->NOC);
    $holder->Place = $place !== '' ? $place : $holder->EventNOC;
    $holder->Archers = array();

    if ($archer !== '') {
        $holder->Archers[] = array('Archer' => $archer);
    }

    return rec_clean_text(serialize(array($holder)), 65535);
}
