<?php
/**
 * Result'Anseo — rankings by Ianseo event as PDF (Ianseo's printout style) or CSV.
 *   export.php?type=ranking-pdf|ranking-csv&p=<base64url JSON options, see ra_ranking()>
 */
define('RA_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/resultanseo.php';

checkFullACL(AclQualification, '', AclReadOnly);
$tid = ra_tour_id();
if (!$tid) {
    http_response_code(400);
    exit('Ouvrez d’abord une compétition dans Ianseo.');
}
$raw = base64_decode(strtr((string)($_GET['p'] ?? ''), '-_', '+/'), true);
$opt = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
try {
    $r = ra_ranking($tid, $opt);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    exit($e->getMessage());
}
$tour = $r['tournament'];
$code = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$tour['ToCode']) ?: 'competition';
$golds = (string)$tour['ToGolds'] ?: '10';
$xnine = (string)$tour['ToXNine'] ?: '9';
$type = (string)($_GET['type'] ?? '');

if ($type === 'ranking-csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="classement-' . $code . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // Excel reads the accents
    $head = ['Épreuve', 'Hors épreuve', 'Rang', 'Licence', 'Nom', 'Prénom', 'Catégorie', 'Code club', 'Club', 'Départ', 'Cible'];
    for ($i = 1; $i <= $r['numDist']; $i++) {
        $head[] = 'Distance ' . $i;
    }
    array_push($head, 'Total', $golds, $xnine);
    fputcsv($out, [$r['title'], (string)$tour['ToName'], date('d/m/Y H:i')], ';');
    fputcsv($out, $head, ';');
    foreach ($r['groups'] as $g) {
        foreach ($g['rows'] as $e) {
            fputcsv($out, array_merge([$g['label'], !empty($g['offEvent']) ? 'oui' : '', $e['rank'] ?: '', $e['code'], $e['name'], $e['firstName'], $e['category'], $e['clubCode'], $e['club'], $e['session'], $e['target']],
                array_slice($e['dist'], 0, $r['numDist']), [$e['score'], $e['gold'], $e['xnine']]), ';');
        }
    }
    fclose($out);
    exit;
}

if ($type === 'ranking-pdf') {
    require_once 'Common/pdf/ResultPDF.inc.php';
    $pdf = new ResultPDF($r['title']);
    // ResultPDF opens the first page itself.
    $n = $r['numDist'];
    $distW = $n > 4 ? 11 : 13;
    $fixed = 10 + 13 + 15 + $n * $distW + 14 + 9 + 9;
    $nameW = (int)floor((190 - $fixed) * 0.5);
    $clubW = 190 - $fixed - $nameW;
    $header = function (array $g) use ($pdf, $n, $distW, $nameW, $clubW, $golds, $xnine) {
        $pdf->SetFont($pdf->FontStd, 'B', 10);
        $pdf->SetFillColor(231, 238, 249);
        $pdf->Cell(0, 7, $g['label'] . '  (' . $g['count'] . ')' . (!empty($g['offEvent']) ? '  —  hors épreuve' : ''), 1, 1, 'L', 1);
        $pdf->SetFont($pdf->FontStd, 'B', 7.5);
        $pdf->Cell(10, 5, 'Rang', 1, 0, 'C');
        $pdf->Cell($nameW, 5, 'Archer', 1, 0, 'L');
        $pdf->Cell(13, 5, 'Cat.', 1, 0, 'C');
        $pdf->Cell($clubW, 5, 'Club', 1, 0, 'L');
        $pdf->Cell(15, 5, 'Cible', 1, 0, 'C');
        for ($i = 1; $i <= $n; $i++) {
            $pdf->Cell($distW, 5, 'Dist. ' . $i, 1, 0, 'R');
        }
        $pdf->Cell(14, 5, 'Total', 1, 0, 'R');
        $pdf->Cell(9, 5, $golds, 1, 0, 'R');
        $pdf->Cell(9, 5, $xnine, 1, 1, 'R');
    };
    if (!$r['groups']) {
        $pdf->SetFont($pdf->FontStd, '', 10);
        $pdf->Cell(0, 8, 'Aucun archer classé pour cette sélection.', 0, 1, 'L');
    }
    if (!empty($r['withoutEvent'])) {
        $pdf->SetFont($pdf->FontStd, 'I', 8);
        $pdf->Cell(0, 6, $r['withoutEvent'] . ' engagement(s) sans épreuve Ianseo correspondante (arme et classe) ne figurent pas dans ce classement.', 0, 1, 'L');
    }
    foreach ($r['groups'] as $g) {
        if (!$pdf->SamePage(18)) {
            $pdf->AddPage();
        }
        $header($g);
        foreach ($g['rows'] as $e) {
            if (!$pdf->SamePage(5)) {
                $pdf->AddPage();
                $header($g);
            }
            $pdf->SetFont($pdf->FontStd, '', 8);
            $pdf->Cell(10, 5, $e['rank'] ? (string)$e['rank'] : '', 1, 0, 'C');
            $pdf->Cell($nameW, 5, mb_substr($e['name'] . ' ' . $e['firstName'], 0, 34), 1, 0, 'L');
            $pdf->Cell(13, 5, str_replace(' ', '', $e['category']), 1, 0, 'C');
            $pdf->Cell($clubW, 5, mb_substr($e['club'], 0, 34), 1, 0, 'L');
            $pdf->Cell(15, 5, $e['target'] !== '' ? $e['session'] . '-' . $e['target'] : '', 1, 0, 'C');
            for ($i = 0; $i < $n; $i++) {
                $pdf->Cell($distW, 5, (string)($e['dist'][$i] ?? ''), 1, 0, 'R');
            }
            $pdf->SetFont($pdf->FontStd, 'B', 8);
            $pdf->Cell(14, 5, (string)$e['score'], 1, 0, 'R');
            $pdf->SetFont($pdf->FontStd, '', 8);
            $pdf->Cell(9, 5, (string)$e['gold'], 1, 0, 'R');
            $pdf->Cell(9, 5, (string)$e['xnine'], 1, 1, 'R');
        }
        $pdf->Ln(4);
    }
    $pdf->Output('classement-' . $code . '.pdf', 'I');
    exit;
}

http_response_code(400);
echo 'Export inconnu.';
