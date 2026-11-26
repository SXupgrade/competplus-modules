<?php
/**
 * Tirage au sort — server side: history storage and independent proof check.
 *
 * Data lives in Ianseo's ModulesParameters, following the store convention:
 *   MpModule = 'toss', MpParameter = 'history',
 *   MpTournament = the open competition (0 outside a competition),
 *   MpValue = {"v":1,"items":[proof, …]} (newest first, 50 max).
 * Written with direct SQL: Ianseo's setModuleParameter() serializes values and
 * replaces MpTournament 0 by the open competition.
 */

if (!defined('TOSS_DIR')) {
    exit;
}

const TOSS_MODULE = 'toss';
const TOSS_HISTORY_MAX = 50;

function toss_tournament_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function toss_history(int $tourId): array
{
    $rs = safe_r_sql("SELECT MpValue FROM ModulesParameters WHERE MpModule='toss' AND MpParameter='history' AND MpTournament=" . $tourId);
    $row = $rs ? safe_fetch($rs) : null;
    $data = $row ? json_decode((string)$row->MpValue, true) : null;
    return is_array($data) && is_array($data['items'] ?? null) ? $data['items'] : [];
}

function toss_history_put(int $tourId, array $items): void
{
    $json = json_encode(['v' => 1, 'items' => array_slice(array_values($items), 0, TOSS_HISTORY_MAX)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    safe_w_sql("DELETE FROM ModulesParameters WHERE MpModule='toss' AND MpParameter='history' AND MpTournament=" . $tourId);
    safe_w_sql("INSERT INTO ModulesParameters SET MpModule='toss', MpParameter='history', MpTournament=" . $tourId . ', MpValue=' . StrSafe_DB($json));
}

/** Same canonical form as the browser: keys sorted, JSON.stringify defaults. */
function toss_canonical_json($value): string
{
    return json_encode(toss_sort_keys($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function toss_sort_keys($value)
{
    if (!is_array($value)) {
        return $value;
    }
    $isList = $value === [] || array_keys($value) === range(0, count($value) - 1);
    if ($isList) {
        return array_map('toss_sort_keys', $value);
    }
    ksort($value, SORT_STRING);
    foreach ($value as $k => $v) {
        $value[$k] = toss_sort_keys($v);
    }
    return $value;
}

function toss_unbiased_index(string $hexHash, int $count): int
{
    $max = 256 - (256 % $count);
    foreach ([$hexHash, $hexHash . $hexHash] as $hex) {
        foreach (str_split($hex, 2) as $pair) {
            $byte = hexdec($pair);
            if ($byte < $max) {
                return $byte % $count;
            }
        }
    }
    return hexdec(substr($hexHash, 0, 2)) % $count;
}

/**
 * Re-computes a revealed proof from scratch: the commitment must match the
 * sealed payload, and the result must follow from seed, nonce and options.
 * @return string '' when valid, otherwise the reason
 */
function toss_verify_proof(array $p): string
{
    foreach (['mode', 'options', 'seed', 'nonce', 'createdAt', 'commitment', 'drawHash', 'resultIndex', 'result'] as $k) {
        if (!array_key_exists($k, $p)) {
            return "Champ manquant : $k";
        }
    }
    $options = $p['mode'] === 'coin' ? ['HEADS', 'TAILS'] : array_values((array)$p['options']);
    if (count($options) < 2 || count($options) > 256) {
        return 'Nombre d’options invalide.';
    }
    $payload = toss_canonical_json([
        'version' => (int)($p['version'] ?? 1), 'mode' => (string)$p['mode'], 'label' => (string)($p['label'] ?? ''),
        'options' => $options, 'seed' => (string)$p['seed'], 'nonce' => (string)$p['nonce'], 'createdAt' => (string)$p['createdAt'],
    ]);
    if (!hash_equals(hash('sha256', $payload), (string)$p['commitment'])) {
        return 'L’engagement ne correspond pas au tirage scellé.';
    }
    $drawHash = hash('sha256', toss_canonical_json([
        'purpose' => 'ffta-modules:toss:draw:v1', 'commitment' => (string)$p['commitment'],
        'seed' => (string)$p['seed'], 'nonce' => (string)$p['nonce'], 'options' => $options,
    ]));
    if (!hash_equals($drawHash, (string)$p['drawHash'])) {
        return 'Le hash du tirage ne correspond pas.';
    }
    $index = toss_unbiased_index($drawHash, count($options));
    if ($index !== (int)$p['resultIndex'] || $options[$index] !== $p['result']) {
        return 'Le résultat ne découle pas du tirage scellé.';
    }
    return '';
}

function toss_csrf_token(): string
{
    if (empty($_SESSION['toss_csrf'])) {
        $_SESSION['toss_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['toss_csrf'];
}
