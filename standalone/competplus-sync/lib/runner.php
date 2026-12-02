<?php
/**
 * Synchro Compet+ — runs the automatic flows that are due, for the scheduled task (sync.php) and
 * for an open module page (api.php?action=tick).
 *   import    every N min: new archers added, départs created; changes and cancellations kept in
 *             the "pending" list of the module, never applied without the organiser
 *   targets   every N min, sent only when they changed
 *   payments  every N min (needs the Greffe module)
 *   results   every N min, published only when something changed
 * A failure is logged and retried at the next turn; it never stops the other flows.
 */

require_once __DIR__ . '/inscriptions.php';
require_once __DIR__ . '/results.php';

function cs_due(array $last, int $everyMinutes, bool $force): bool
{
    if ($force || empty($last['at'])) {
        return true;
    }
    return time() - strtotime((string)$last['at']) >= $everyMinutes * 60 - 5;
}

/** Runs the due flows of one competition; returns [flow => message]. */
function cs_run_due(int $tid, bool $force = false): array
{
    $cfg = cs_cfg($tid);
    $state = cs_state($tid);
    $done = [];
    foreach (CS_FLOWS as $flow) {
        if (!$cfg[$flow]['on'] || !cs_due($state['last'][$flow] ?? [], $cfg[$flow]['every'], $force)) {
            continue;
        }
        try {
            switch ($flow) {
                case 'import':
                    $plan = cs_import_plan($tid);
                    $auto = $plan;
                    $auto['change'] = [];
                    $res = cs_import_apply($tid, $auto, []);
                    cs_save_pending($tid, $plan);
                    $msg = $res['created'] . ' archer(s) ajouté(s)' . ($res['sessions'] ? ', ' . $res['sessions'] . ' départ(s) créé(s)' : '')
                        . (count($plan['change']) ? ', ' . count($plan['change']) . ' changement(s) à valider' : '')
                        . (count($plan['cancelled']) ? ', ' . count($plan['cancelled']) . ' annulation(s) signalée(s)' : '');
                    cs_mark($tid, 'import', true, $msg);
                    if ($res['created'] || $res['sessions'] || $plan['change'] || $plan['cancelled']) {
                        cs_log($tid, 'import', $plan['change'] || $plan['cancelled'] || $res['notices'] ? 'warn' : 'ok', $msg . ($res['notices'] ? ' — ' . implode(' ; ', $res['notices']) : ''));
                    }
                    break;
                case 'targets':
                    $r = cs_push_targets($tid, true);
                    $msg = !empty($r['skipped']) ? 'inchangées' : $r['placed'] . ' cible(s) envoyée(s)';
                    if (!empty($r['skipped'])) {
                        cs_mark($tid, 'targets', true, 'Cibles inchangées depuis le dernier envoi');
                    }
                    break;
                case 'payments':
                    $r = cs_sync_payments($tid);
                    $msg = $r['imported'] . ' repris, ' . $r['updated'] . ' envoyé(s)';
                    break;
                case 'results':
                    $r = cs_publish_results($tid, true);
                    $msg = !empty($r['skipped']) ? 'inchangés' : $r['scores'] . ' score(s) publiés';
                    if (!empty($r['skipped'])) {
                        cs_mark($tid, 'results', true, 'Résultats inchangés depuis la dernière publication');
                    }
                    break;
            }
            $done[$flow] = $msg ?? 'ok';
        } catch (Throwable $e) {
            cs_mark($tid, $flow, false, $e->getMessage());
            cs_log($tid, $flow, 'error', $e->getMessage());
            $done[$flow] = 'erreur : ' . $e->getMessage();
        }
    }
    return $done;
}

/** Keeps what the import could not apply by itself, for the organiser (onglet Synchroniser). */
function cs_save_pending(int $tid, array $plan): void
{
    $state = cs_state($tid);
    $state['pending'] = ['at' => gmdate('c'), 'change' => $plan['change'], 'cancelled' => $plan['cancelled'], 'skipped' => $plan['skipped']];
    cs_state_save($tid, $state);
}

/** Competitions with at least one automatic flow. */
function cs_auto_tournaments(): array
{
    $out = [];
    foreach (cs_rows("SELECT MpTournament, MpValue FROM ModulesParameters WHERE MpModule='" . CS_MODULE . "' AND MpParameter='cfg' AND MpTournament>0") as $r) {
        $cfg = json_decode((string)$r['MpValue'], true) ?: [];
        foreach (CS_FLOWS as $f) {
            if (!empty($cfg[$f]['on'])) {
                $out[] = (int)$r['MpTournament'];
                break;
            }
        }
    }
    return $out;
}

/** The scheduled task's own key (for the URL form) and its last visit. */
function cs_cron_key(): string
{
    $key = (string)cs_param_get(CS_MODULE, 'cronKey', 0);
    if ($key === '') {
        $key = bin2hex(random_bytes(16));
        cs_param_set(CS_MODULE, 'cronKey', 0, $key);
    }
    return $key;
}
