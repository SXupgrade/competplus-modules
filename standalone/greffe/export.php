<?php
/**
 * Greffe — downloads: financial report (CSV for a spreadsheet, PDF in the style of Ianseo's
 * printouts) and invoices (PDF). Read right on Ianseo's Accreditation feature is enough.
 *   export.php?type=report-csv | report-pdf | invoice&n=<number in the sequence>
 */
define('GRF_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/greffe.php';

use CompetplusModules\Greffe\Ledger;

checkFullACL(AclAccreditation, 'acStandard', AclReadOnly);
$tid = grf_tour_id();
if (!$tid) {
    http_response_code(400);
    exit('Ouvrez d’abord une compétition dans Ianseo.');
}
$type = (string)($_GET['type'] ?? '');
$bundle = grf_bundle($tid);
$ledger = Ledger::build($bundle);
$report = grf_report($bundle, $ledger);
$code = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($bundle['tournament']['code'] ?? 'competition')) ?: 'competition';
$eur = fn(int $c): string => number_format($c / 100, 2, ',', '');

if ($type === 'report-csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="greffe-bilan-' . $code . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // Excel reads the accents
    $row = fn(array $cells) => fputcsv($out, $cells, ';');
    $row(['Bilan financier', (string)($bundle['tournament']['name'] ?? ''), date('d/m/Y H:i')]);
    $row([]);
    $row(['Attendu', $eur($report['dueCents'])]);
    $row(['Encaissé', $eur($report['collectedCents'])]);
    $row(['Reste dû', $eur($report['outstandingCents'])]);
    $row(['Trop-perçu (avoirs)', $eur($report['creditCents'])]);
    $row(['Exonérations (prix non demandé)', $eur($report['exemptCents'])]);
    $row(['Archers', $report['people'], 'Départs', $report['departures'], 'Paiements annulés', $report['cancelled']]);
    $row([]);
    $row(['Moyen de paiement', 'Paiements', 'Montant']);
    foreach ($report['byMethod'] as $m) {
        $row([$m['method'], $m['count'], $eur($m['amountCents'])]);
    }
    $row([]);
    $row(['Tarif', 'Rang du départ', 'Départs', 'Dû', 'Encaissé']);
    foreach ($report['byTariff'] as $t) {
        $row([$t['tariff'], $t['rank'], $t['departures'], $eur($t['dueCents']), $eur($t['paidCents'])]);
    }
    $row([]);
    $row(['Club', 'Code', 'Archers', 'Départs', 'Dû', 'Encaissé', 'Avoir', 'Reste']);
    foreach ($report['byClub'] as $c) {
        $row([$c['name'], $c['code'], $c['people'], $c['departures'], $eur($c['dueCents']), $eur($c['paidCents']), $eur($c['creditCents']), $eur(max(0, $c['balanceCents']))]);
    }
    $row([]);
    $row(['Détail par départ']);
    $row(['Club', 'Archer', 'Licence', 'Départ', 'Rang', 'Arme / catégorie', 'Tarif', 'Prix', 'Payé', 'Exonéré']);
    foreach ($ledger['people'] as $p) {
        foreach ($p['departures'] as $d) {
            $row([$p['club']['name'], $p['name'], $p['code'], $d['sessionLabel'] ?: ('Départ ' . $d['session']), $d['rank'], trim($d['division'] . ' ' . $d['cls']),
                $d['exempt'] ? '' : ($d['tariffLabel'] ?: 'Grille Ianseo'), $eur($d['priceCents']), $eur($d['paidCents']), $d['exempt'] ? 'oui' : '']);
        }
    }
    $row([]);
    $row(['Journal des paiements']);
    $row(['Date (UTC)', 'Payeur', 'Moyen', 'Référence', 'Origine', 'Montant', 'Annulé le', 'Saisi par']);
    foreach ($bundle['payments'] as $p) {
        $v = grf_payment_view($p);
        $row([$p['at'] ?? '', $p['payer']['label'] ?? '', $v['methodText'], $p['reference'] ?? '', $v['sourceText'], $eur((int)($p['amountCents'] ?? 0)), $p['cancelledAt'] ?? '', $p['by'] ?? '']);
    }
    fclose($out);
    exit;
}

require_once 'Common/pdf/ResultPDF.inc.php';

/** Two-column table rows: label left, amount right. */
function grf_pdf_rows($pdf, array $header, array $rows, array $widths, array $align): void
{
    if (implode('', $header) !== '') {
        $pdf->SetFont($pdf->FontStd, 'B', 8);
        $pdf->SetFillColor(231, 238, 249);
        foreach ($header as $i => $h) {
            $pdf->Cell($widths[$i], 6, $h, 1, 0, $align[$i], 1);
        }
        $pdf->Ln();
    }
    $pdf->SetFont($pdf->FontStd, '', 8);
    foreach ($rows as $r) {
        if (!$pdf->SamePage(6)) {
            $pdf->AddPage();
        }
        foreach ($r as $i => $cell) {
            $pdf->Cell($widths[$i], 5.5, (string)$cell, 1, 0, $align[$i]);
        }
        $pdf->Ln();
    }
    $pdf->Ln(4);
}

function grf_pdf_title($pdf, string $text): void
{
    if (!$pdf->SamePage(20)) {
        $pdf->AddPage();
    }
    $pdf->SetFont($pdf->FontStd, 'B', 11);
    $pdf->Cell(0, 7, $text, 0, 1, 'L');
}

if ($type === 'report-pdf') {
    $pdf = new ResultPDF('Bilan financier de la greffe');
    // ResultPDF opens the first page itself.
    $pdf->SetFont($pdf->FontStd, '', 9);
    $pdf->Cell(0, 5, 'État au ' . date('d/m/Y à H:i') . ' · ' . $report['people'] . ' archers · ' . $report['departures'] . ' départs', 0, 1, 'L');
    $pdf->Ln(2);
    grf_pdf_title($pdf, 'Synthèse');
    grf_pdf_rows($pdf, ['', 'Montant'], [
        ['Attendu', grf_money($report['dueCents'])],
        ['Encaissé', grf_money($report['collectedCents'])],
        ['Reste dû', grf_money($report['outstandingCents'])],
        ['Trop-perçu (avoirs)', grf_money($report['creditCents'])],
        ['Exonérations (prix non demandé)', grf_money($report['exemptCents'])],
    ], [120, 60], ['L', 'R']);
    grf_pdf_title($pdf, 'Par moyen de paiement');
    grf_pdf_rows($pdf, ['Moyen', 'Paiements', 'Montant'], array_map(fn($m) => [$m['method'], $m['count'], grf_money($m['amountCents'])], $report['byMethod']) ?: [['Aucun paiement', '', '']], [100, 30, 50], ['L', 'R', 'R']);
    grf_pdf_title($pdf, 'Par tarif et rang de départ');
    grf_pdf_rows($pdf, ['Tarif', 'Rang', 'Départs', 'Dû', 'Encaissé'], array_map(fn($t) => [$t['tariff'], $t['rank'] === 1 ? '1er' : $t['rank'] . 'e', $t['departures'], grf_money($t['dueCents']), grf_money($t['paidCents'])], $report['byTariff']), [70, 20, 20, 35, 35], ['L', 'C', 'R', 'R', 'R']);
    grf_pdf_title($pdf, 'Par club');
    grf_pdf_rows($pdf, ['Club', 'Archers', 'Dû', 'Encaissé', 'Reste'], array_map(fn($c) => [mb_substr($c['name'] . ' (' . $c['code'] . ')', 0, 55), $c['people'], grf_money($c['dueCents']), grf_money($c['paidCents']), grf_money(max(0, $c['balanceCents']))], $report['byClub']), [80, 20, 27, 27, 26], ['L', 'R', 'R', 'R', 'R']);
    grf_pdf_title($pdf, 'Journal des paiements');
    $log = [];
    foreach ($bundle['payments'] as $p) {
        $v = grf_payment_view($p);
        $log[] = [substr(str_replace('T', ' ', (string)($p['at'] ?? '')), 0, 16), mb_substr((string)($p['payer']['label'] ?? ''), 0, 40), $v['methodText'], $v['sourceText'], (empty($p['cancelledAt']) ? '' : 'annulé ') . grf_money((int)($p['amountCents'] ?? 0))];
    }
    grf_pdf_rows($pdf, ['Date (UTC)', 'Payeur', 'Moyen', 'Origine', 'Montant'], $log ?: [['', 'Aucun paiement', '', '', '']], [30, 62, 25, 33, 30], ['L', 'L', 'L', 'L', 'R']);
    $pdf->Output('greffe-bilan-' . $code . '.pdf', 'I');
    exit;
}

if ($type === 'invoice') {
    $inv = grf_invoice($tid, (int)($_GET['n'] ?? 0));
    if (!$inv) {
        http_response_code(404);
        exit('Facture introuvable.');
    }
    $org = (array)($inv['organizer'] ?? []);
    $pdf = new ResultPDF('Facture ' . ($inv['number'] ?? ''));
    // ResultPDF opens the first page itself.
    $pdf->SetFont($pdf->FontStd, 'B', 12);
    $pdf->Cell(95, 6, (string)($org['name'] ?? '') ?: (string)($inv['tournament']['name'] ?? ''), 0, 0, 'L');
    $pdf->Cell(0, 6, 'Facture ' . ($inv['number'] ?? ''), 0, 1, 'R');
    $pdf->SetFont($pdf->FontStd, '', 9);
    $orgLines = array_filter(array_merge(explode("\n", (string)($org['address'] ?? '')), [(string)($org['legalId'] ?? '')]));
    $right = ['Date : ' . date('d/m/Y', strtotime((string)($inv['issuedAt'] ?? 'now'))), (string)($inv['tournament']['name'] ?? '')];
    for ($i = 0; $i < max(count($orgLines), count($right)); $i++) {
        $pdf->Cell(95, 5, (string)(array_values($orgLines)[$i] ?? ''), 0, 0, 'L');
        $pdf->Cell(0, 5, (string)($right[$i] ?? ''), 0, 1, 'R');
    }
    $pdf->Ln(6);
    $pdf->SetFont($pdf->FontStd, 'B', 10);
    $pdf->Cell(0, 6, 'Facturé à : ' . ($inv['payer']['name'] ?? ''), 0, 1, 'L');
    $pdf->SetFont($pdf->FontStd, '', 9);
    foreach (array_filter(explode("\n", (string)($inv['payer']['address'] ?? ''))) as $line) {
        $pdf->Cell(0, 5, $line, 0, 1, 'L');
    }
    $pdf->Ln(4);
    $rows = array_map(fn($l) => [mb_substr($l['person'] . ' — ' . implode(' · ', array_filter([$l['rank'] === 1 ? '1er départ' : $l['rank'] . 'e départ', $l['sessionLabel'], $l['category'], $l['tariff']])), 0, 95), grf_money((int)$l['amountCents'])], $inv['lines'] ?? []);
    grf_pdf_rows($pdf, ['Désignation', 'Montant'], $rows, [150, 30], ['L', 'R']);
    $total = (int)($inv['totalCents'] ?? 0);
    $paid = (int)($inv['paidCents'] ?? 0);
    grf_pdf_rows($pdf, ['', ''], [['Total', grf_money($total)], ['Déjà réglé', grf_money($paid)], ['Reste à payer', grf_money(max(0, $total - $paid))]], [150, 30], ['R', 'R']);
    if (!empty($org['mention'])) {
        $pdf->SetFont($pdf->FontStd, 'I', 8);
        $pdf->Cell(0, 5, (string)$org['mention'], 0, 1, 'L');
    }
    $pdf->Output('facture-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string)($inv['number'] ?? '')) . '.pdf', 'I');
    exit;
}

http_response_code(400);
echo 'Export inconnu.';
