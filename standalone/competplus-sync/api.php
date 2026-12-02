<?php
/**
 * Synchro Compet+ — JSON actions. Reads with GET; writes with GET + session token (shared-hosting
 * WAFs block POST, see competplus-store), JSON payloads in base64url ("p").
 * Rights: settings and sending need Ianseo's Competition right (cData) in read/write; the import
 * also needs Participants (pEntries), checked where it writes.
 */
define('CS_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/runner.php';
require_once __DIR__ . '/lib/quiver.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function cs_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$tid = cs_tour_id();
if (!$tid) {
    cs_out(['ok' => false, 'message' => 'Ouvrez d’abord une compétition dans Ianseo.'], 400);
}
$level = (int)checkFullACL(AclCompetition, 'cData', AclReadOnly, false);
$canWrite = $level >= AclReadWrite;
$canRoot = (int)checkFullACL(AclRoot, '', AclReadOnly, false) >= AclReadWrite;
$action = (string)($_GET['action'] ?? 'state');
$q = fn(string $k): string => trim((string)($_GET[$k] ?? ''));
$payload = function () use ($q): array {
    $raw = base64_decode(strtr($q('p'), '-_', '+/'), true);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data)) {
        throw new InvalidArgumentException('Données illisibles.');
    }
    return $data;
};

function cs_view_state(int $tid, bool $canWrite, bool $canRoot): array
{
    global $CFG;
    $tour = cs_tournament($tid);
    $state = cs_state($tid);
    $key = $canRoot || $canWrite ? cs_cron_key() : '';
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    return [
        'tournament' => ['id' => (int)$tour['ToId'], 'code' => $tour['ToCode'], 'name' => $tour['ToName'], 'where' => $tour['ToWhere'], 'from' => $tour['ToWhenFrom']],
        'tokens' => ['inscriptions' => cs_token('inscriptions', $tid), 'results' => cs_token('results', $tid)],
        'checked' => $state['checked'] ?? [],
        'cfg' => cs_cfg($tid),
        'last' => $state['last'] ?? new stdClass(),
        'pending' => $state['pending'] ?? null,
        'links' => count(cs_links($tid)),
        'log' => array_slice(cs_json_get('log', $tid), 0, 60),
        'cron' => [
            'seen' => (string)cs_param_get(CS_MODULE, 'cronSeen', 0),
            'command' => 'php ' . __DIR__ . '/sync.php',
            'url' => $key !== '' ? $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $CFG->ROOT_DIR . 'Modules/Custom/competplus-sync/sync.php?key=' . $key : '',
        ],
        'urls' => cs_urls(),
        'defaultUrls' => CS_DEFAULT_URLS,
        'greffe' => cs_greffe_available(),
        'quiver' => cs_quiver_status(),
        'canWrite' => $canWrite,
        'canRoot' => $canRoot,
        'version' => CS_VERSION,
    ];
}

try {
    if ($action !== 'state') {
        if (!$canWrite) {
            cs_out(['ok' => false, 'message' => 'Votre compte Ianseo peut consulter la synchronisation, pas la modifier (droit « Compétition »).'], 403);
        }
        if (!hash_equals(cs_csrf_token(), $q('token'))) {
            cs_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
        }
    }
    $extra = [];
    switch ($action) {
        case 'state':
            break;
        case 'saveToken':
            // Stored only once the server accepted it, as Compet+ does.
            $kind = $q('kind') === 'results' ? 'results' : 'inscriptions';
            $token = $q('value');
            $state = cs_state($tid);
            if ($token === '') {
                cs_set_token($kind, $tid, '');
                unset($state['checked'][$kind]);
                cs_state_save($tid, $state);
                cs_log($tid, 'links', 'ok', $kind === 'results' ? 'Liaison resultats retirée' : 'Liaison inscriptions retirée');
                break;
            }
            if ($kind === 'inscriptions') {
                $data = cs_insc('GET', '/api/v1/registrations/sync/competition', $token);
                $data = $data['data'] ?? $data;
                if (!is_array($data['competition'] ?? null)) {
                    throw new RuntimeException('Ce code ne correspond à aucune compétition.');
                }
                $desc = cs_describe_competition($data);
            } else {
                $docs = cs_check_results_token($token);
                $desc = 'jeton accepté par resultats.competplus.fr (' . count($docs['documents'] ?? []) . ' document(s) en ligne)';
            }
            cs_set_token($kind, $tid, $token);
            $state = cs_state($tid);
            $state['checked'][$kind] = ['at' => gmdate('c'), 'description' => $desc];
            cs_state_save($tid, $state);
            cs_log($tid, 'links', 'ok', ($kind === 'results' ? 'resultats.competplus.fr lié : ' : 'inscriptions.competplus.fr lié : ') . $desc);
            $extra['description'] = $desc;
            break;
        case 'preview':
            $plan = cs_import_plan($tid);
            cs_save_pending($tid, $plan);
            $extra['plan'] = $plan;
            break;
        case 'apply':
            $ids = array_values(array_filter(array_map('trim', explode(',', $q('ids')))));
            $plan = cs_import_plan($tid);
            $res = cs_import_apply($tid, $plan, $ids);
            $plan = cs_import_plan($tid); // what is left
            cs_save_pending($tid, $plan);
            $msg = $res['created'] . ' archer(s) ajouté(s), ' . $res['changed'] . ' changement(s) appliqué(s)' . ($res['sessions'] ? ', ' . $res['sessions'] . ' départ(s) créé(s)' : '');
            cs_mark($tid, 'import', true, $msg);
            cs_log($tid, 'import', $res['notices'] ? 'warn' : 'ok', $msg . ($res['notices'] ? ' — ' . implode(' ; ', $res['notices']) : ''));
            $extra['result'] = $res;
            $extra['plan'] = $plan;
            break;
        case 'targets':
            $extra['result'] = cs_push_targets($tid);
            break;
        case 'payments':
            $extra['result'] = cs_sync_payments($tid);
            break;
        case 'results':
            $extra['result'] = cs_publish_results($tid);
            break;
        case 'tick':
            $extra['ran'] = cs_run_due($tid);
            break;
        case 'saveCfg':
            $in = $payload();
            $cfg = cs_cfg($tid);
            foreach (CS_FLOWS as $f) {
                if (isset($in[$f])) {
                    $cfg[$f]['on'] = !empty($in[$f]['on']);
                    $cfg[$f]['every'] = max(1, min(1440, (int)($in[$f]['every'] ?? $cfg[$f]['every'])));
                }
            }
            cs_json_set('cfg', $tid, $cfg);
            break;
        case 'saveUrls':
            if (!$canRoot) {
                cs_out(['ok' => false, 'message' => 'Réservé au droit Ianseo « Root ».'], 403);
            }
            $in = $payload();
            $urls = [];
            foreach (CS_DEFAULT_URLS as $k => $def) {
                $u = rtrim(trim((string)($in[$k] ?? '')), '/');
                if ($u !== '' && $u !== $def) {
                    if (!preg_match('#^https?://[^\s/]+#', $u)) {
                        throw new InvalidArgumentException("Adresse invalide : $u");
                    }
                    $urls[$k] = $u;
                }
            }
            cs_json_set('urls', 0, $urls);
            break;
        case 'newCronKey':
            cs_param_set(CS_MODULE, 'cronKey', 0, bin2hex(random_bytes(16)));
            break;
        case 'clearLog':
            cs_json_set('log', $tid, []);
            break;
        default:
            cs_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
    }
    cs_out(['ok' => true, 'state' => cs_view_state($tid, $canWrite, $canRoot)] + $extra);
} catch (InvalidArgumentException $e) {
    cs_out(['ok' => false, 'message' => $e->getMessage()], 400);
} catch (RuntimeException $e) {
    $flow = in_array($action, ['targets', 'payments', 'results', 'apply', 'preview'], true) ? ($action === 'apply' || $action === 'preview' ? 'import' : $action) : '';
    if ($flow !== '') {
        cs_mark($tid, $flow, false, $e->getMessage());
        cs_log($tid, $flow, 'error', $e->getMessage());
    }
    $code = (int)$e->getCode();
    cs_out(['ok' => false, 'message' => $e->getMessage()], in_array($code, [403, 423], true) ? $code : 502);
} catch (Throwable $e) {
    cs_out(['ok' => false, 'message' => 'Erreur : ' . $e->getMessage()], 500);
}
