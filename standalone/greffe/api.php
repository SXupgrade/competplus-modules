<?php
/**
 * Greffe — JSON actions. Reads with GET; writes with GET + session token (shared-hosting WAFs
 * block POST, see competplus-store), and Ianseo's Accreditation read/write right.
 */
define('GRF_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/greffe.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$level = (int)checkFullACL(AclAccreditation, 'acStandard', AclReadOnly);

function grf_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$tid = grf_tour_id();
if (!$tid) {
    grf_out(['ok' => false, 'message' => 'Ouvrez d’abord une compétition dans Ianseo.'], 400);
}
$action = (string)($_GET['action'] ?? 'desk');
$q = fn(string $k): string => trim((string)($_GET[$k] ?? ''));
$ids = function () use ($q): ?array {
    $raw = $q('entryIds');
    return $raw === '' ? null : array_values(array_filter(array_map('intval', explode(',', $raw))));
};
try {
    if ($action !== 'desk') {
        if ($level < AclReadWrite) {
            grf_out(['ok' => false, 'message' => 'Votre compte peut consulter la greffe, pas la modifier (droit « Accréditation »).'], 403);
        }
        if (!hash_equals(grf_csrf_token(), $q('token'))) {
            grf_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
        }
    }
    $extra = [];
    switch ($action) {
        case 'desk':
            break;
        case 'pay':
            $amount = $q('amount') === '' ? null : (int)round((float)str_replace(',', '.', $q('amount')) * 100);
            $keys = array_values(array_filter(array_map('trim', explode(',', $q('keys')))));
            $extra['payment'] = grf_pay($tid, $q('kind'), $q('key'), $ids(), $q('method'), $q('methodLabel'), $q('reference'), $amount, $keys);
            break;
        case 'cancel':
            grf_cancel_payment($tid, $q('id'));
            break;
        case 'checkin':
            grf_checkin($tid, $q('key'), $q('on') === '1');
            break;
        case 'document':
            grf_document($tid, $q('key'), $q('doc'), $q('on') === '1');
            break;
        case 'note':
            grf_note($tid, $q('key'), $q('note'));
            break;
        case 'exempt':
            grf_exempt($tid, $q('key'), $q('on') === '1');
            break;
        case 'config':
            // Sent as base64url JSON: shared-hosting firewalls reject braces and quotes in a URL.
            $raw = $q('cfg') !== '' ? base64_decode(strtr($q('cfg'), '-_', '+/'), true) : $q('config');
            $cfg = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($cfg)) {
                throw new InvalidArgumentException('Réglages illisibles.');
            }
            grf_save_config($tid, $cfg);
            break;
        case 'invoice':
            $extra['invoice'] = grf_issue_invoice($tid, $q('kind'), $q('key'), $q('payerName'), $q('payerAddress'));
            break;
        default:
            grf_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
    }
    grf_out(['ok' => true, 'desk' => grf_desk($tid)] + $extra);
} catch (InvalidArgumentException $e) {
    grf_out(['ok' => false, 'message' => $e->getMessage()], 400);
} catch (Throwable $e) {
    grf_out(['ok' => false, 'message' => 'Erreur : ' . $e->getMessage()], 500);
}
