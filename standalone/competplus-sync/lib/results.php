<?php
/**
 * Synchro Compet+ — publication on resultats.competplus.fr (POST /api/v1/results/publish/{token}).
 *
 * Same payload as Compet+ (core/services/results-publish.mapper.js), built from Ianseo's tables:
 *   - one épreuve per Ianseo event (Individuals / Events), labelled with the event name; an archer
 *     in no event is grouped by division + class, like Compet+;
 *   - only archers who take part in the class ranking (EnIndClEvent = 1);
 *   - rank: the event rank (IndRank), else the class rank (QuClRank); score; target "01A";
 *     scores per distance when the départ has 2 distances or more;
 *   - archers who refused publication (Compet+'s CompetPlusPrivacy record) are sent as
 *     "Archer #<id>" without licence, as Compet+ does.
 * Qualifications only in this version; elimination rounds come later.
 */

require_once __DIR__ . '/core.php';

/**
 * Archers who refuse the publication of their name, as Compet+ stores it: 'gdpr.optout.<EnId>' for
 * the competition, else the legacy 'optout.<EnId>' (competition, then global). The canonical row
 * wins, so an archer whose refusal was withdrawn in Compet+ ('0') is published again.
 */
function cs_opt_outs(int $t): array
{
    $canon = $legT = $leg0 = [];
    foreach (cs_rows("SELECT MpParameter, MpTournament, MpValue FROM ModulesParameters WHERE MpModule='CompetPlusPrivacy'
            AND ((MpParameter LIKE 'gdpr.optout.%' AND MpTournament=$t) OR (MpParameter LIKE 'optout.%' AND MpTournament IN ($t, 0)))") as $r) {
        $p = (string)$r['MpParameter'];
        $on = in_array(trim((string)$r['MpValue']), ['1', 'true'], true);
        if (strpos($p, 'gdpr.optout.') === 0) {
            $canon[(int)substr($p, 12)] = $on;
        } elseif ((int)$r['MpTournament'] === $t) {
            $legT[(int)substr($p, 7)] = $on;
        } else {
            $leg0[(int)substr($p, 7)] = $on;
        }
    }
    return array_filter($canon + $legT + $leg0);
}

function cs_results_payload(int $tid): array
{
    $t = (int)$tid;
    $events = array_column(cs_rows("SELECT EvCode, EvEventName, EvNumQualified, EvProgr FROM Events WHERE EvTournament=$t AND EvTeamEvent=0 ORDER BY EvProgr"), null, 'EvCode');
    $ind = [];
    foreach (cs_rows("SELECT IndId, IndEvent, IndRank FROM Individuals WHERE IndTournament=$t") as $r) {
        $ind[(int)$r['IndId']][] = $r;
    }
    $distances = [];
    foreach (cs_rows("SELECT DiSession, MAX(DiDistance) n FROM DistanceInformation WHERE DiTournament=$t AND DiType='Q' GROUP BY DiSession") as $r) {
        $distances[(int)$r['DiSession']] = max(1, min(8, (int)$r['n']));
    }
    $optOut = cs_opt_outs($t);
    $dist = [];
    for ($i = 1; $i <= 8; $i++) {
        $dist[] = "q.QuD{$i}Score AS d$i";
    }
    $groups = [];
    $order = [];
    foreach (cs_rows("SELECT e.EnId, e.EnCode, e.EnName, e.EnFirstName, e.EnSex, e.EnDivision, e.EnClass, e.EnIndFEvent, c.CoName, c.CoNameComplete,
            q.QuSession, q.QuTarget, q.QuLetter, q.QuScore, q.QuClRank, " . implode(', ', $dist) . "
        FROM Entries e INNER JOIN Qualifications q ON q.QuId=e.EnId LEFT JOIN Countries c ON c.CoId=e.EnCountry
        WHERE e.EnTournament=$t AND e.EnAthlete=1 AND e.EnIndClEvent=1
        ORDER BY e.EnName, e.EnFirstName") as $e) {
        $id = (int)$e['EnId'];
        $memberships = $ind[$id] ?? [[ 'IndEvent' => '', 'IndRank' => 0]];
        foreach ($memberships as $m) {
            $code = (string)$m['IndEvent'];
            $key = $code !== '' && isset($events[$code]) ? 'ev:' . $code : 'cd:' . $e['EnDivision'] . '|' . $e['EnClass'];
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'label' => $code !== '' && isset($events[$code]) ? (string)$events[$code]['EvEventName'] : (trim($e['EnClass'] . ' ' . $e['EnDivision']) ?: 'Individuel'),
                    'category' => $e['EnClass'] ?: null,
                    'division' => $e['EnDivision'] ?: null,
                    'gender' => (int)$e['EnSex'] ? 'F' : 'M',
                    'isTeam' => false,
                    'participants' => [],
                ];
                if ($code !== '' && (int)($events[$code]['EvNumQualified'] ?? 0) > 0) {
                    $groups[$key]['qualificationPlaces'] = (int)$events[$code]['EvNumQualified'];
                }
                $order[$key] = $code !== '' && isset($events[$code]) ? (int)$events[$code]['EvProgr'] : 10000 + count($order);
            } elseif ($groups[$key]['division'] !== $e['EnDivision']) {
                $groups[$key]['division'] = null; // an épreuve over several divisions
            }
            $score = (int)$e['QuScore'];
            $rank = (int)$m['IndRank'] ?: (int)$e['QuClRank'];
            $hidden = isset($optOut[$id]);
            $p = [
                'archerName' => $hidden ? "Archer #$id" : (trim($e['EnFirstName'] . ' ' . $e['EnName']) ?: $e['EnCode']),
                'fftaLicence' => $hidden || trim($e['EnCode']) === '' ? null : trim($e['EnCode']),
                'club' => (string)($e['CoName'] ?: $e['CoNameComplete']) ?: null,
                'targetNumber' => (int)$e['QuTarget'] > 0 && $e['QuLetter'] !== '' ? str_pad((string)$e['QuTarget'], 2, '0', STR_PAD_LEFT) . $e['QuLetter'] : null,
                'rank' => $score > 0 && $rank > 0 ? $rank : null,
                'score' => $score > 0 ? $score : null,
                'isFinal' => (bool)$e['EnIndFEvent'],
                'sourceParticipantId' => (string)$id,
            ];
            $n = $distances[(int)$e['QuSession']] ?? 1;
            if ($n >= 2) {
                $p['distanceScores'] = array_map(fn($i) => (int)$e["d$i"], range(1, $n));
            }
            $groups[$key]['participants'][] = $p;
        }
    }
    uksort($groups, fn($a, $b) => $order[$a] <=> $order[$b]);
    return ['events' => array_values($groups)];
}

/** Checks a publish token: the competition's documents list answers for a valid token only. */
function cs_check_results_token(string $token): array
{
    if ($token === '') {
        throw new RuntimeException('Jeton de publication vide.');
    }
    $res = cs_results('GET', '/api/v1/results/publish/' . rawurlencode($token) . '/documents');
    return $res['data'] ?? $res;
}

/** Publishes; with $onlyIfChanged, nothing is sent when nothing changed since the last publication. */
function cs_publish_results(int $tid, bool $onlyIfChanged = false): array
{
    $token = cs_token('results', $tid);
    if ($token === '') {
        throw new RuntimeException('Aucun jeton de publication resultats pour cette compétition (onglet Liaisons).');
    }
    $payload = cs_results_payload($tid);
    if (!$payload['events']) {
        throw new RuntimeException('Rien à publier : aucun archer classé dans cette compétition.');
    }
    $hash = md5(json_encode($payload));
    if ($onlyIfChanged && (cs_state($tid)['last']['results']['hash'] ?? '') === $hash) {
        return ['skipped' => true];
    }
    $res = cs_results('POST', '/api/v1/results/publish/' . rawurlencode($token), $payload);
    $res = $res['data'] ?? $res;
    $scores = 0;
    $people = 0;
    foreach ($payload['events'] as $ev) {
        $people += count($ev['participants']);
        $scores += count(array_filter($ev['participants'], fn($p) => $p['score'] !== null));
    }
    $msg = count($payload['events']) . " épreuve(s), $people participant(s), $scores score(s) publiés";
    cs_mark($tid, 'results', true, $msg, ['hash' => $hash]);
    cs_log($tid, 'results', 'ok', $msg);
    return ['events' => count($payload['events']), 'participants' => $people, 'scores' => $scores, 'server' => $res];
}
