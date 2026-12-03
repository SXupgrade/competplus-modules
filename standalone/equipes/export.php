<?php
/**
 * Équipes — printouts in Ianseo's own PDF layout (ResultPDF: competition header, logos, footer).
 *   export.php?type=list[&event=CODE]     team lists: every archer of each team
 *   export.php?type=ranking[&event=CODE]  team ranking: every archer's score, * = not counted
 * Without event: every team event of the competition. Right: Participants (read).
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/teams.php';
require_once 'Common/pdf/ResultPDF.inc.php';

CheckTourSession(true);
checkFullACL(AclParticipants, 'pEntries', AclReadOnly);

$tid = eq_tour_id();
$ranking = ($_GET['type'] ?? 'list') === 'ranking';
$only = trim((string)($_GET['event'] ?? ''));
$state = eq_state($tid);
$people = [];
foreach ($state['entries'] as $e) {
    $people[$e['id']] = $e;
}
$countries = [];
foreach ($state['countries'] as $c) {
    $countries[$c['id']] = $c;
}
$events = array_values(array_filter($state['events'], fn($ev) => $only === '' || $ev['code'] === $only));

$pdf = new ResultPDF($ranking ? 'Classement des équipes' : 'Liste des équipes');
$pdf->SetAutoPageBreak(true, 20);
$W = $pdf->getPageWidth() - 20;
$first = true;
if (!$events) {
    $pdf->SetFont($pdf->FontStd, '', 11);
    $pdf->Cell($W, 8, 'Aucune épreuve par équipe configurée dans cette compétition.', 0, 1);
}
$star = false;
foreach ($events as $ev) {
    $teams = $ev['teams'];
    if ($ranking) {
        $teams = array_values(array_filter($teams, fn($t) => $t['members']));
    }
    if (!$first) {
        $pdf->AddPage();
    }
    $first = false;
    $pdf->SetFont($pdf->FontStd, 'B', 12);
    $pdf->SetFillColor(220, 228, 240);
    $pdf->Cell($W, 7, $ev['code'] . ' — ' . $ev['name'], 1, 1, 'L', 1);
    $pdf->SetFont($pdf->FontStd, '', 8);
    $field = ['club 2 si renseigné, sinon club', 'club (champ 1)', 'club 2 (champ 2)', 'club 3 (champ 3)'][$ev['mode']] ?? '';
    $pdf->Cell($W, 5, ($ev['mixed'] ? 'Mixte' : 'Non mixte') . ' · ' . $ev['scores'] . ' scores comptés · équipes formées avec : ' . $field, 0, 1);
    $pdf->Ln(1);
    if (!$teams) {
        $pdf->SetFont($pdf->FontStd, 'I', 9);
        $pdf->Cell($W, 6, 'Aucune équipe.', 0, 1);
        continue;
    }
    foreach ($teams as $t) {
        $n = max(1, count($t['members']));
        $pdf->SamePage(7 + 5 * $n + 2);
        $pdf->SetFont($pdf->FontStd, 'B', 10);
        $pdf->SetFillColor(240, 240, 240);
        $head = ($ranking ? ($t['rank'] ? $t['rank'] . '.  ' : '—  ') : '') . $t['code'] . '  ' . $t['name'];
        $tail = $ranking ? ($t['complete'] ? $t['total'] . ' pts  (' . $t['gold'] . ' / ' . $t['xnine'] . ')' : 'incomplète') : ($t['complete'] ? count($t['members']) . ' archer(s)' : 'incomplète — manque ' . $t['missing']);
        $pdf->Cell($W - 55, 6, $head, 'LTB', 0, 'L', 1);
        $pdf->Cell(55, 6, $tail, 'RTB', 1, 'R', 1);
        $pdf->SetFont($pdf->FontStd, '', 9);
        if (!$t['members']) {
            $pdf->Cell($W, 5, 'Aucun archer.', 0, 1);
        }
        foreach ($t['members'] as $m) {
            $p = $people[$m['id']] ?? null;
            if (!$p) {
                continue;
            }
            $pdf->Cell(6, 5, '', 0, 0);
            $pdf->Cell(22, 5, $p['licence'], 0, 0);
            if ($ranking) {
                $pdf->Cell($W - 6 - 22 - 26 - 30, 5, $p['name'], 0, 0);
                $pdf->Cell(26, 5, $p['div'] . ' ' . $p['cls'], 0, 0);
                $star = $star || !$m['counted'];
                $pdf->SetFont($pdf->FontStd, $m['counted'] ? 'B' : '', 9);
                $pdf->Cell(30, 5, $p['score'] . ($m['counted'] ? '  ' : ' *'), 0, 1, 'R');
                $pdf->SetFont($pdf->FontStd, '', 9);
            } else {
                $club = $countries[$p['c1']]['name'] ?? '';
                $pdf->Cell($W - 6 - 22 - 26 - 60 - 16, 5, $p['name'], 0, 0);
                $pdf->Cell(26, 5, $p['div'] . ' ' . $p['cls'], 0, 0);
                $pdf->Cell(60, 5, mb_strimwidth($club, 0, 34, '…'), 0, 0);
                $pdf->Cell(16, 5, $p['session'] ? 'départ ' . $p['session'] : '', 0, 1, 'R');
            }
        }
        $pdf->Ln(2);
    }
}
if ($ranking && $star) {
    $pdf->Ln(2);
    $pdf->SetFont($pdf->FontStd, 'I', 8);
    $pdf->Cell($W, 5, '* score non compté dans le total de l’équipe (seuls les meilleurs scores de chaque équipe comptent).', 0, 1);
}
$pdf->Output(($ranking ? 'classement-equipes' : 'liste-equipes') . ($only !== '' ? '-' . $only : '') . '.pdf', 'I');
