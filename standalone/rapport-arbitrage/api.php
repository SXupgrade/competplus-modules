<?php
/**
 * Rapport d'arbitrage — JSON actions: state (read), save (GET + session token, answers as
 * base64url JSON: shared-hosting firewalls block POST and braces in URLs).
 */
define('RAR_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/rapport.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function rar_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$tid = rar_tour_id();
if (!$tid) {
    rar_out(['ok' => false, 'message' => 'Ouvrez d’abord une compétition dans Ianseo.'], 400);
}
if ((int)checkFullACL(AclCompetition, 'cFinalReport', AclReadOnly, false) < AclReadOnly) {
    rar_out(['ok' => false, 'message' => 'Accès refusé (droit « Compétition › Rapport final »).'], 403);
}
$action = (string)($_GET['action'] ?? 'state');
try {
    if ($action === 'save') {
        if (!hash_equals(rar_csrf_token(), (string)($_GET['token'] ?? ''))) {
            rar_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
        }
        $raw = base64_decode(strtr((string)($_GET['p'] ?? ''), '-_', '+/'), true);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || !is_array($data['answers'] ?? null)) {
            throw new InvalidArgumentException('Données illisibles.');
        }
        $n = rar_save($tid, $data['answers']);
        rar_out(['ok' => true, 'saved' => $n, 'answers' => (object)rar_answers($tid)]);
    }
    rar_out(['ok' => true, 'state' => rar_state($tid)]);
} catch (InvalidArgumentException $e) {
    rar_out(['ok' => false, 'message' => $e->getMessage()], 400);
} catch (RuntimeException $e) {
    rar_out(['ok' => false, 'message' => $e->getMessage()], in_array($e->getCode(), [403, 423], true) ? $e->getCode() : 500);
} catch (Throwable $e) {
    rar_out(['ok' => false, 'message' => 'Erreur : ' . $e->getMessage()], 500);
}
