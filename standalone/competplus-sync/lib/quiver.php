<?php
/**
 * Synchro Compet+ — Quiver+ readiness. Quiver+ talks to Compet+'s API (pairing, roles, team accounts,
 * scoring, desk): this module does not serve it, it checks what Compet+ needs and points to the
 * Compet+ screen that shows the pairing QR codes (Équipe & appareils).
 */

require_once __DIR__ . '/core.php';

function cs_quiver_status(): array
{
    global $CFG;
    $dir = dirname(__DIR__, 2) . '/competplus';
    $installed = is_file($dir . '/index.html') && is_dir($dir . '/api');
    $version = '';
    if ($installed && is_file($dir . '/app/release-info.json')) {
        $info = json_decode((string)file_get_contents($dir . '/app/release-info.json'), true);
        $version = (string)($info['version'] ?? '');
    }
    // Same check as Compet+'s Quiver+ API (Controller::requireRegisteredInstall()).
    $type = strtolower(trim((string)cs_param_get('CompetPlusLicense', 'license.type', 0)));
    $registered = in_array($type, ['archer', 'organizer', 'admin'], true);
    $base = $CFG->ROOT_DIR . 'Modules/Custom/competplus/';
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    $local = $host === '' || preg_match('/^(localhost|127\.|\[?::1)/', $host);
    return [
        'competplus' => ['installed' => $installed, 'version' => $version, 'url' => $base . 'index.html'],
        'registered' => $registered,
        'licenseType' => $type,
        'storeUrl' => is_dir(dirname(__DIR__, 2) . '/competplus-store') ? $CFG->ROOT_DIR . 'Modules/Custom/competplus-store/' : '',
        'teamUrl' => $base . 'index.html#/team',
        'licenseUrl' => $base . 'index.html#/settings',
        'address' => ($host !== '' ? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . $host) : '') . $base,
        'addressIsLocal' => (bool)$local,
        'ready' => $installed && $registered,
    ];
}
