<?php
/**
 * Synchro Compet+ — settings, tokens, journal and HTTP.
 *
 * Tokens are stored exactly where Compet+ (web) stores them, so that a token typed in one is used
 * by the other: ModulesParameters, MpModule "CompetPlus", competition 0,
 *   inscriptionsSync.code.<ToId>   sync code of the competition on inscriptions.competplus.fr
 *   resultsSync.token.<ToId>       publish token of the competition on resultats.competplus.fr
 * The module's own data: MpModule "CompetPlusSync"
 *   competition 0:     urls {inscriptions, results} (other servers, for tests), cronKey, cronSeen
 *   per competition:   cfg (automatic flows), state (last runs, pending changes), links
 *                      (Ianseo EnId ↔ inscriptions entry id), log (last 200 lines)
 */

const CS_MODULE = 'CompetPlusSync';
const CS_COMPETPLUS = 'CompetPlus';
const CS_DEFAULT_URLS = ['inscriptions' => 'https://inscriptions.competplus.fr', 'results' => 'https://resultats.competplus.fr'];
const CS_TOKEN_KEYS = ['inscriptions' => 'inscriptionsSync.code.', 'results' => 'resultsSync.token.'];
const CS_FLOWS = ['import', 'targets', 'payments', 'results'];
const CS_LOG_MAX = 200;

function cs_tour_id(): int
{
    return !empty($_SESSION['TourId']) ? (int)$_SESSION['TourId'] : 0;
}

function cs_csrf_token(): string
{
    if (empty($_SESSION['cs_csrf'])) {
        $_SESSION['cs_csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['cs_csrf'];
}

function cs_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

function cs_one(string $sql): ?array
{
    return cs_rows($sql)[0] ?? null;
}

// ── ModulesParameters (written in SQL: Ianseo's helpers turn competition 0 into the open one) ──

function cs_param_get(string $module, string $param, int $tid): ?string
{
    $row = cs_one('SELECT MpValue FROM ModulesParameters WHERE MpModule=' . StrSafe_DB($module) . ' AND MpParameter=' . StrSafe_DB($param) . ' AND MpTournament=' . (int)$tid);
    return $row ? (string)$row['MpValue'] : null;
}

function cs_param_set(string $module, string $param, int $tid, ?string $value): void
{
    if ($value === null) {
        safe_w_sql('DELETE FROM ModulesParameters WHERE MpModule=' . StrSafe_DB($module) . ' AND MpParameter=' . StrSafe_DB($param) . ' AND MpTournament=' . (int)$tid);
        return;
    }
    safe_w_sql('REPLACE INTO ModulesParameters (MpModule, MpParameter, MpTournament, MpValue) VALUES ('
        . StrSafe_DB($module) . ', ' . StrSafe_DB($param) . ', ' . (int)$tid . ', ' . StrSafe_DB($value) . ')');
}

function cs_json_get(string $param, int $tid, array $default = []): array
{
    $raw = cs_param_get(CS_MODULE, $param, $tid);
    $data = $raw !== null ? json_decode($raw, true) : null;
    return is_array($data) ? $data : $default;
}

function cs_json_set(string $param, int $tid, array $value): void
{
    cs_param_set(CS_MODULE, $param, $tid, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

// ── Tokens (shared with Compet+) ──────────────────────────────────────────

function cs_token(string $kind, int $tid): string
{
    return trim((string)cs_param_get(CS_COMPETPLUS, CS_TOKEN_KEYS[$kind] . $tid, 0));
}

function cs_set_token(string $kind, int $tid, string $token): void
{
    $token = trim($token);
    cs_param_set(CS_COMPETPLUS, CS_TOKEN_KEYS[$kind] . $tid, 0, $token === '' ? null : $token);
}

function cs_urls(): array
{
    $urls = cs_json_get('urls', 0) + CS_DEFAULT_URLS;
    foreach ($urls as $k => $u) {
        $urls[$k] = rtrim((string)$u, '/');
    }
    return $urls;
}

// ── Settings and state per competition ────────────────────────────────────

/** Automatic flows. targets: sent when they changed; others: every N minutes. */
function cs_cfg(int $tid): array
{
    $cfg = cs_json_get('cfg', $tid);
    $def = ['import' => ['on' => false, 'every' => 15], 'targets' => ['on' => false, 'every' => 2], 'payments' => ['on' => false, 'every' => 30], 'results' => ['on' => false, 'every' => 5]];
    foreach ($def as $flow => $d) {
        $cfg[$flow] = array_merge($d, is_array($cfg[$flow] ?? null) ? $cfg[$flow] : []);
        $cfg[$flow]['on'] = !empty($cfg[$flow]['on']);
        $cfg[$flow]['every'] = max(1, min(1440, (int)$cfg[$flow]['every']));
    }
    return $cfg;
}

function cs_state(int $tid): array
{
    return cs_json_get('state', $tid, ['last' => [], 'pending' => null]);
}

function cs_state_save(int $tid, array $state): void
{
    cs_json_set('state', $tid, $state);
}

function cs_mark(int $tid, string $flow, bool $ok, string $message, array $extra = []): void
{
    $state = cs_state($tid);
    $state['last'][$flow] = array_merge($state['last'][$flow] ?? [], $extra, ['at' => gmdate('c'), 'ok' => $ok, 'message' => $message]);
    cs_state_save($tid, $state);
}

function cs_log(int $tid, string $flow, string $level, string $message): void
{
    $log = cs_json_get('log', $tid);
    array_unshift($log, ['at' => gmdate('c'), 'flow' => $flow, 'level' => $level, 'message' => mb_substr($message, 0, 400)]);
    cs_json_set('log', $tid, array_slice($log, 0, CS_LOG_MAX));
}

/** Links Ianseo EnId → inscriptions entry id, written by the import. */
function cs_links(int $tid): array
{
    return cs_json_get('links', $tid);
}

// ── HTTP ──────────────────────────────────────────────────────────────────

/**
 * JSON call. Returns the decoded body; throws RuntimeException with the server's message on
 * an error (HTTP ≥ 400, ok=false, unreadable answer, network).
 */
function cs_http(string $method, string $url, array $headers = [], ?array $body = null, int $timeout = 20): array
{
    $hdr = ['Accept: application/json', 'User-Agent: Ianseo-CompetPlusSync'];
    foreach ($headers as $k => $v) {
        $hdr[] = $k . ': ' . $v;
    }
    $payload = null;
    if ($body !== null) {
        $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $hdr[] = 'Content-Type: application/json';
    }
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $hdr,
            CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false]);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException('Serveur injoignable (' . parse_url($url, PHP_URL_HOST) . ') : ' . $err);
        }
    } else {
        $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $hdr), 'content' => $payload ?? '', 'timeout' => $timeout, 'ignore_errors' => true]]);
        $raw = @file_get_contents($url, false, $ctx);
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int)$m[1];
            }
        }
        if ($raw === false) {
            throw new RuntimeException('Serveur injoignable (' . parse_url($url, PHP_URL_HOST) . ').');
        }
    }
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) {
        throw new RuntimeException('Réponse illisible de ' . parse_url($url, PHP_URL_HOST) . ' (HTTP ' . $status . ').');
    }
    if ($status >= 400 || (isset($data['ok']) && $data['ok'] === false)) {
        $msg = (string)($data['message'] ?? $data['error']['message'] ?? $data['error'] ?? ('HTTP ' . $status));
        if ($status === 401 || $status === 403) {
            $msg = 'Jeton refusé (' . $msg . ') : vérifiez qu’il est complet et toujours valable.';
        }
        throw new RuntimeException($msg, $status);
    }
    return $data;
}

function cs_insc(string $method, string $path, string $token, ?array $body = null): array
{
    if ($token === '') {
        throw new RuntimeException('Aucun code de synchro inscriptions pour cette compétition (onglet Liaisons).');
    }
    return cs_http($method, cs_urls()['inscriptions'] . $path, ['X-Sync-Token' => $token], $body);
}

function cs_results(string $method, string $path, ?array $body = null): array
{
    return cs_http($method, cs_urls()['results'] . $path, [], $body, 45);
}

function cs_tournament(int $tid): array
{
    $t = cs_one('SELECT ToId, ToCode, ToName, ToWhere, ToWhenFrom, ToWhenTo, ToIocCode, ToType, ToCategory, ToNumDist FROM Tournament WHERE ToId=' . (int)$tid);
    if (!$t) {
        throw new InvalidArgumentException('Compétition introuvable.');
    }
    return $t;
}
