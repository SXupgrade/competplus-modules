<?php
/**
 * Rapport d'arbitrage — reads and writes Ianseo's final report tables:
 *   FinalReportQ  the questions (shared by every competition): this module adds the FFTA ones
 *                 (lib/schema.php, ids "F…"), next to Ianseo's own, which it never touches;
 *   FinalReportA  the answers, one row per question and competition (FraQuestion, FraTournament,
 *                 FraAnswer), written exactly as Ianseo's Competition › Final report screen does.
 * So Ianseo's own screen, its export and a competition backup carry the answers too.
 */

require_once __DIR__ . '/schema.php';

const RAR_MODULE = 'RapportArbitrage';

function rar_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function rar_csrf_token(): string
{
    if (empty($_SESSION['rar_csrf'])) {
        $_SESSION['rar_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['rar_csrf'];
}

function rar_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

/**
 * Puts the FFTA questions in FinalReportQ, once per version of the schema (marker in
 * ModulesParameters, competition 0, written in SQL as Ianseo's helpers would use the open
 * competition). Questions this module no longer has are removed; answers are always kept.
 */
function rar_install_questions(bool $force = false): void
{
    $sig = RAR_SCHEMA_VERSION . ':' . md5(json_encode(array_map(fn($q) => [$q['id'], $q['status'], $q['type'], $q['question'], $q['options']], rar_schema())));
    $mod = StrSafe_DB(RAR_MODULE);
    if (!$force) {
        $cur = rar_rows("SELECT MpValue FROM ModulesParameters WHERE MpModule=$mod AND MpParameter='schema' AND MpTournament=0");
        if (($cur[0]['MpValue'] ?? '') === $sig) {
            return;
        }
    }
    $ids = [];
    foreach (rar_schema() as $q) {
        $ids[] = StrSafe_DB($q['id']);
        safe_w_sql("REPLACE INTO FinalReportQ (FrqId, FrqStatus, FrqQuestion, FrqTip, FrqType, FrqOptions) VALUES ("
            . StrSafe_DB($q['id']) . ', ' . (int)$q['status'] . ', ' . StrSafe_DB(mb_substr($q['question'], 0, 250)) . ", 'FFTA', "
            . (int)$q['type'] . ', ' . StrSafe_DB($q['options']) . ')');
    }
    safe_w_sql("DELETE FROM FinalReportQ WHERE FrqId LIKE 'F%' AND FrqTip='FFTA' AND FrqId NOT IN (" . implode(',', $ids) . ')');
    safe_w_sql("REPLACE INTO ModulesParameters (MpModule, MpParameter, MpTournament, MpValue) VALUES ($mod, 'schema', 0, " . StrSafe_DB($sig) . ')');
}

function rar_tournament(int $tid): array
{
    $t = rar_rows('SELECT ToId, ToCode, ToName, ToWhere, ToWhenFrom, ToWhenTo, ToCommitee, ToComDescr, ToType, ToTypeName, ToCategory FROM Tournament WHERE ToId=' . (int)$tid)[0] ?? null;
    if (!$t) {
        throw new InvalidArgumentException('Compétition introuvable.');
    }
    return $t;
}

/** Answers saved for this competition: [questionId => answer]. */
function rar_answers(int $tid): array
{
    $out = [];
    foreach (rar_rows("SELECT FraQuestion, FraAnswer FROM FinalReportA WHERE FraTournament=" . (int)$tid . " AND FraQuestion LIKE 'F%'") as $r) {
        $out[$r['FraQuestion']] = (string)$r['FraAnswer'];
    }
    return $out;
}

/** What Ianseo already knows, offered for the questions that have no answer yet. */
function rar_prefill(int $tid): array
{
    $t = (int)$tid;
    $tour = rar_tournament($tid);
    $staff = [];
    foreach (rar_rows("SELECT TiType, TRIM(CONCAT(TiGivenName, ' ', TiName)) n FROM TournamentInvolved WHERE TiTournament=$t ORDER BY TiName, TiGivenName") as $r) {
        $staff[(int)$r['TiType']][] = $r['n'];
    }
    $names = fn(array $types) => implode(', ', array_merge(...array_map(fn($k) => $staff[$k] ?? [], $types)));
    $ses = rar_rows("SELECT COUNT(*) n, COALESCE(SUM(SesTar4Session),0) tg FROM Session WHERE SesTournament=$t AND SesType='Q'")[0] ?? ['n' => 0, 'tg' => 0];
    $people = rar_rows("SELECT COUNT(DISTINCT IF(EnCode='', EnId, EnCode)) n FROM Entries WHERE EnTournament=$t AND EnAthlete=1")[0]['n'] ?? 0;
    $faces = array_map(fn($r) => get_text($r['TfName'], 'Tournament', '', true),
        rar_rows("SELECT DISTINCT TfName FROM Entries INNER JOIN TargetFaces ON TfTournament=EnTournament AND TfId=EnTargetFace WHERE EnTournament=$t ORDER BY TfName"));
    $code = preg_replace('/\D/', '', (string)$tour['ToCommitee']);
    return [
        'from' => $tour['ToWhenFrom'] !== '0000-00-00' ? $tour['ToWhenFrom'] : '',
        'to' => $tour['ToWhenTo'] !== '0000-00-00' ? $tour['ToWhenTo'] : '',
        'department' => strlen($code) >= 4 ? substr($code, 2, 2) : '',
        'region' => strlen($code) >= 2 ? substr($code, 0, 2) : '',
        'club' => (string)$tour['ToComDescr'],
        'clubCode' => (string)$tour['ToCommitee'],
        'chairJudge' => $names([5]),
        'judges' => $names([1, 20, 21, 22]),
        'trainees' => $names([25]),
        'type' => trim(str_replace('_', ' ', preg_replace('/^Type_/', '', (string)$tour['ToTypeName']))),
        'targets' => (int)$ses['tg'] ? (string)(int)$ses['tg'] : '',
        'sessions' => (int)$ses['n'] ? (string)(int)$ses['n'] : '',
        'participants' => $people ? (string)$people : '',
        'faces' => implode(', ', $faces),
        'juryChair' => $names([7]),
        'jury' => $names([4]),
        'juryAlt' => $names([8]),
        'where' => (string)$tour['ToWhere'],
        'today' => date('Y-m-d'),
    ];
}

/** Everything the screen needs. */
function rar_state(int $tid): array
{
    rar_install_questions();
    $tour = rar_tournament($tid);
    $form = rar_form_of($tour);
    $prefill = rar_prefill($tid);
    $questions = array_map(function ($q) use ($prefill) {
        $out = ['id' => $q['id'], 'type' => $q['type'], 'question' => $q['question'],
            'options' => $q['type'] >= 3 ? explode('|', $q['options']) : [], 'ui' => $q['ui'] ?? '',
            'row' => $q['row'] ?? '', 'day' => $q['day'] ?? 0, 'short' => $q['short'] ?? ''];
        if (!empty($q['prefill'])) {
            $out['prefill'] = (string)($prefill[$q['prefill']] ?? '');
        }
        return $out;
    }, rar_questions($form));
    $level = (int)checkFullACL(AclCompetition, 'cFinalReport', AclReadOnly, false);
    return [
        'tournament' => ['id' => (int)$tour['ToId'], 'code' => $tour['ToCode'], 'name' => $tour['ToName'], 'where' => $tour['ToWhere'], 'from' => $tour['ToWhenFrom'], 'to' => $tour['ToWhenTo']],
        'form' => $form,
        'title' => rar_form_title($form),
        'questions' => $questions,
        'answers' => (object)rar_answers($tid),
        'canWrite' => $level >= AclReadWrite && !IsBlocked(BIT_BLOCK_REPORT),
        'locked' => IsBlocked(BIT_BLOCK_REPORT),
    ];
}

/**
 * Saves answers ([questionId => value]) of the competition's form, as Ianseo does
 * (REPLACE INTO FinalReportA; yes/no = "1"/"0", several choices joined with "|").
 */
function rar_save(int $tid, array $answers): int
{
    if ((int)checkFullACL(AclCompetition, 'cFinalReport', AclReadOnly, false) < AclReadWrite) {
        throw new RuntimeException('Votre compte Ianseo n’a pas le droit de modifier le rapport final (droit « Compétition › Rapport final »).', 403);
    }
    if (IsBlocked(BIT_BLOCK_REPORT)) {
        throw new RuntimeException('Le rapport est verrouillé dans Ianseo (Compétition › Sécurité › Verrouillage, « Rapport final »).', 423);
    }
    rar_install_questions();
    $known = [];
    foreach (rar_questions(rar_form_of(rar_tournament($tid))) as $q) {
        $known[$q['id']] = $q;
    }
    $n = 0;
    foreach ($answers as $id => $value) {
        $q = $known[(string)$id] ?? null;
        if (!$q || $q['type'] < 0) {
            continue;
        }
        if (is_array($value)) {
            $value = implode('|', array_map('strval', $value));
        }
        $value = trim((string)$value);
        if ($q['type'] === 2 && !in_array($value, ['', '0', '1'], true)) {
            throw new InvalidArgumentException('Réponse invalide : ' . $q['question']);
        }
        if ($q['type'] === 3 && $value !== '' && !in_array($value, explode('|', $q['options']), true)) {
            throw new InvalidArgumentException('Réponse invalide : ' . $q['question']);
        }
        if ($q['type'] === 0 && ($q['ui'] ?? '') === 'date' && $value !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new InvalidArgumentException('Date invalide : ' . $q['question']);
        }
        $max = $q['type'] === 0 && ctype_digit($q['options']) ? max((int)$q['options'], 10) : 5000;
        safe_w_sql('REPLACE INTO FinalReportA (FraQuestion, FraTournament, FraAnswer) VALUES ('
            . StrSafe_DB($q['id']) . ', ' . (int)$tid . ', ' . StrSafe_DB(mb_substr($value, 0, $max)) . ')');
        $n++;
    }
    return $n;
}
