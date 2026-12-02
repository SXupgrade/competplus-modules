<?php
/**
 * Synchro Compet+ — scheduled task. Runs the automatic flows that are due, for every competition
 * that has some (Synchroniser tab).
 *
 *   Command line (cron), every minute or every 5 minutes:
 *     * * * * *  php /path/to/ianseo/Modules/Custom/competplus-sync/sync.php
 *   Web (hosting without cron, or an online "cron" service), the key is shown in the module:
 *     https://my-ianseo/Modules/Custom/competplus-sync/sync.php?key=<key>
 * Options: --tour=<ToId> (only that competition), --force (run every enabled flow now).
 */
$cli = PHP_SAPI === 'cli';
if ($cli) {
    // Ianseo's config.php expects a web request.
    $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/Modules/Custom/competplus-sync/sync.php';
    $_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/Modules/Custom/competplus-sync/sync.php';
}
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/runner.php';
$GLOBALS['CS_CRON'] = true;

if (!$cli) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    if (!hash_equals(cs_cron_key(), (string)($_GET['key'] ?? ''))) {
        http_response_code(403);
        exit("Clé invalide.\n");
    }
}
$opts = $cli ? getopt('', ['tour::', 'force']) : ['tour' => $_GET['tour'] ?? null];
$only = (int)($opts['tour'] ?? 0);
$force = $cli && array_key_exists('force', $opts);

// One run at a time: a slow server must not start a second run on top of the first.
$lock = fopen(sys_get_temp_dir() . '/ianseo-competplus-sync-' . md5(__DIR__) . '.lock', 'c');
if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
    exit("Une synchronisation est déjà en cours.\n");
}
cs_param_set(CS_MODULE, 'cronSeen', 0, gmdate('c'));
$tours = $only ? [$only] : cs_auto_tournaments();
require_once 'Common/Fun_Sessions.inc.php';
foreach ($tours as $tid) {
    // Ianseo's functions work on the open competition (locks, rankings): open it, as Ianseo does.
    if (!CreateTourSession($tid)) {
        echo "[$tid] compétition introuvable\n";
        continue;
    }
    $done = cs_run_due($tid, $force);
    foreach ($done as $flow => $msg) {
        echo "[$tid] $flow : $msg\n";
    }
    if (!$done) {
        echo "[$tid] rien à faire pour l’instant (prochains envois à leur heure)\n";
    }
}
if (!$tours) {
    echo "Aucune synchronisation automatique activée.\n";
}
