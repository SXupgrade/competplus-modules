<?php
/**
 * Archers étrangers — JSON actions. Reads with GET; writes with GET + session token (shared-hosting
 * WAFs block POST, see competplus-store), JSON payloads in base64url ("p").
 * Right: Participants (pEntries), as Ianseo's archer sheet; writes need read-write. Converting
 * archers of the competition also respects Ianseo's participants lock.
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/etrangers.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function ae_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$tid = ae_tour_id();
$canWrite = (int)checkFullACL(AclParticipants, 'pEntries', AclReadOnly, false) >= AclReadWrite;
if ((int)checkFullACL(AclParticipants, 'pEntries', AclReadOnly, false) < AclReadOnly) {
    ae_out(['ok' => false, 'message' => 'Votre compte Ianseo n’a pas accès aux participants.'], 403);
}
$lockPart = $tid && function_exists('IsBlocked') && defined('BIT_BLOCK_PARTICIPANT') && IsBlocked(BIT_BLOCK_PARTICIPANT);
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
$state = function (array $extra = []) use ($tid, $canWrite, $lockPart): void {
    $register = ae_register();
    // An update of Ianseo's lookup tables deletes a whole country: put our archers back.
    $restored = $canWrite ? ae_sync($register) : 0;
    $tour = $tid ? (ae_rows('SELECT ToCode, ToName FROM Tournament WHERE ToId=' . $tid)[0] ?? []) : [];
    $iocs = [];
    foreach ($register as $a) {
        $iocs[$a['ioc']] = ($iocs[$a['ioc']] ?? 0) + 1;
    }
    ae_out(['ok' => true] + $extra + [
        'archers' => array_values($register),
        'countries' => AE_COUNTRIES,
        'used' => $iocs,
        'official' => ae_official_countries(),
        'restored' => $restored,
        'entries' => ae_entries($tid),
        'profiles' => ae_profiles($tid),
        'tournament' => $tour ? ['code' => (string)$tour['ToCode'], 'name' => (string)$tour['ToName']] : null,
        'canWrite' => $canWrite, 'lockPart' => (bool)$lockPart, 'version' => AE_VERSION,
    ]);
};

try {
    if ($action !== 'state') {
        if (!$canWrite) {
            ae_out(['ok' => false, 'message' => 'Votre compte Ianseo ne peut pas modifier les participants (droit « Participants »).'], 403);
        }
        if (!hash_equals(ae_csrf_token(), $q('token'))) {
            ae_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
        }
    }

    switch ($action) {
        case 'state':
            $state();

        case 'save': // add, or edit when "key" is the archer's current key
            $p = $payload();
            $register = ae_register();
            $key = (string)($p['key'] ?? '');
            $old = $key !== '' ? ($register[$key] ?? null) : null;
            if ($key !== '' && !$old) {
                ae_out(['ok' => false, 'message' => 'Cet archer n’est plus dans la liste : rechargez la page.'], 404);
            }
            $ioc = ae_ioc((string)($p['ioc'] ?? ''));
            $others = $register;
            if ($old) {
                unset($others[$key]);
            }
            $taken = ae_taken($ioc, $others);
            if ($old && $old['ioc'] === $ioc) {
                // its own licence is still in Ianseo's table until rewritten
                $taken = array_values(array_diff($taken, [$old['licence']]));
                if (trim((string)($p['licence'] ?? '')) === '' && !empty($old['generated'])) {
                    $p['licence'] = $old['licence']; // keep its unique number
                }
            }
            $a = ae_build($p, $taken);
            if ($old && !empty($old['generated']) && $a['licence'] === $old['licence']) {
                $a['generated'] = true;
            }
            $a['created'] = $old['created'] ?? date('c');
            if ($old) {
                $a['updated'] = date('c');
                unset($register[$key]);
                ae_unwrite($old);
            }
            $register[ae_key($a)] = $a;
            ae_write($a);
            ae_register_save($register);
            $state(['message' => ($old ? 'Archer modifié : ' : 'Archer ajouté : ') . $a['family'] . ' ' . $a['given']
                . ', licence ' . $a['licence'] . ' dans la table ' . $a['ioc'] . '.', 'select' => ae_key($a)]);

        case 'delete':
            $register = ae_register();
            $key = $q('key');
            if (!isset($register[$key])) {
                ae_out(['ok' => false, 'message' => 'Cet archer n’est plus dans la liste : rechargez la page.'], 404);
            }
            $a = $register[$key];
            unset($register[$key]);
            ae_unwrite($a);
            ae_register_save($register);
            $state(['message' => $a['family'] . ' ' . $a['given'] . ' retiré de la table ' . $a['ioc']
                . '. Les compétitions où il est déjà inscrit ne changent pas.']);

        case 'convert':
            if (!$tid) {
                ae_out(['ok' => false, 'message' => 'Ouvrez d’abord une compétition dans Ianseo.'], 400);
            }
            if ($lockPart) {
                ae_out(['ok' => false, 'message' => 'Ianseo verrouille les participants : déverrouillez-les pour continuer.'], 409);
            }
            $items = $payload()['items'] ?? [];
            if (!is_array($items) || !$items) {
                ae_out(['ok' => false, 'message' => 'Cochez au moins un archer.'], 400);
            }
            $done = ae_convert($tid, $items);
            $state(['message' => $done
                ? count($done) . ' archer(s) mis dans la table de leur pays : ' . implode(' ; ', $done) . '.'
                : 'Aucun archer à modifier.']);
    }
    ae_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
} catch (InvalidArgumentException $e) {
    ae_out(['ok' => false, 'message' => $e->getMessage()], 400);
} catch (Throwable $e) {
    ae_out(['ok' => false, 'message' => 'Erreur : ' . $e->getMessage()], 500);
}
