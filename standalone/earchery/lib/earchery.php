<?php
/**
 * eArchery — leaderboards, one per level, shared by everyone on this Ianseo.
 *
 * ModulesParameters: MpModule='earchery', MpParameter='board_<level>',
 * MpTournament=0 (global, written with direct SQL — Ianseo's
 * setModuleParameter() would file it under the open competition),
 * MpValue={"v":1,"items":[{name,score,tens,xs,date,where}, …]} best 20.
 */

if (!defined('EAR_DIR')) {
    exit;
}

const EAR_LEVELS = ['debutant', 'confirme', 'expert'];
const EAR_BOARD_SIZE = 20;
const EAR_MAX_SCORE = 120; // 12 arrows × 10

function ear_board(string $level): array
{
    $rs = safe_r_sql("SELECT MpValue FROM ModulesParameters WHERE MpModule='earchery' AND MpParameter=" . StrSafe_DB('board_' . $level) . " AND MpTournament=0");
    $row = $rs ? safe_fetch($rs) : null;
    $data = $row ? json_decode((string)$row->MpValue, true) : null;
    return is_array($data) && is_array($data['items'] ?? null) ? $data['items'] : [];
}

function ear_board_put(string $level, array $items): void
{
    $p = StrSafe_DB('board_' . $level);
    $json = json_encode(['v' => 1, 'items' => array_values($items)], JSON_UNESCAPED_UNICODE);
    safe_w_sql("DELETE FROM ModulesParameters WHERE MpModule='earchery' AND MpParameter=$p AND MpTournament=0");
    safe_w_sql("INSERT INTO ModulesParameters SET MpModule='earchery', MpParameter=$p, MpTournament=0, MpValue=" . StrSafe_DB($json));
}

/**
 * Adds a game result. Scores are sanity-checked only (this is a game, not a
 * ranking that matters): 0–120, tens and Xs consistent with 12 arrows.
 * @return array{items: array, rank: ?int}
 */
function ear_save(string $level, string $name, int $score, int $tens, int $xs, string $where): array
{
    if (!in_array($level, EAR_LEVELS, true)) {
        throw new InvalidArgumentException('Niveau inconnu.');
    }
    $name = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '');
    $name = mb_substr($name !== '' ? $name : 'Archer anonyme', 0, 20);
    if ($score < 0 || $score > EAR_MAX_SCORE || $tens < 0 || $tens > 12 || $xs < 0 || $xs > $tens || $tens * 10 > $score) {
        throw new InvalidArgumentException('Score invalide.');
    }
    $entry = ['name' => $name, 'score' => $score, 'tens' => $tens, 'xs' => $xs, 'date' => date('Y-m-d'), 'where' => mb_substr($where, 0, 60)];
    $items = ear_board($level);
    $items[] = $entry;
    usort($items, function ($a, $b) {
        return [$b['score'], $b['xs'], $b['tens']] <=> [$a['score'], $a['xs'], $a['tens']];
    });
    $items = array_slice($items, 0, EAR_BOARD_SIZE);
    $rank = null;
    foreach ($items as $i => $it) {
        if ($it === $entry) {
            $rank = $i + 1;
            break;
        }
    }
    ear_board_put($level, $items);
    return ['items' => $items, 'rank' => $rank];
}

function ear_csrf_token(): string
{
    if (empty($_SESSION['ear_csrf'])) {
        $_SESSION['ear_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['ear_csrf'];
}
