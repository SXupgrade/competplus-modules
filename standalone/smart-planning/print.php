<?php
/**
 * Smart planning — the programme as a modern PDF, from the same data as Ianseo's own "Programme"
 * PDF (Scheduler::GetSchedule()). print.php[?day=YYYY-MM-DD]
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/planning.php';
require_once __DIR__ . '/lib/pdf.php';

checkFullACL(AclCompetition, 'cSchedule', AclReadOnly);
$tid = sp_tour_id();
if (!$tid) {
    exit('Ouvrez d’abord une compétition dans Ianseo.');
}
$only = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['day'] ?? '')) ? (string)$_GET['day'] : '';
$cards = array_values(array_filter(sp_program($tid), fn($c) => $only === '' || $c['day'] === $only));

$pdf = new SpPdf('Programme', sp_tournament($tid));
$pdf->AddPage();
$W = $pdf->getPageWidth();
$X0 = 14;
$XT = $X0 + 32;   // colour bar
$XC = $XT + 5;    // texts
$WC = $W - 14 - $XC;

$colour = function (array $c): array {
    switch ($c['kind']) {
        case 'session': return [37, 99, 235];
        case 'warm': return [147, 180, 245];
        case 'finals': return [21, 128, 61];
        case 'finwarm': return [134, 199, 158];
        default: return !empty($c['targets']) ? [124, 58, 237] : [100, 116, 139];
    }
};

if (!$cards) {
    $pdf->SetFont('helvetica', 'I', 11);
    $pdf->SetTextColorArray(SpPdf::MUTED);
    $pdf->Cell(0, 10, 'Le programme est vide.', 0, 1, 'C');
}

$day = null;
$prevStart = null;
foreach ($cards as $c) {
    $title = $c['title'] . ($c['loc'] !== '' && $c['sub'] === '' && !$c['lines'] ? ' (' . $c['loc'] . ')' : '');
    $parts = [];
    if ($title !== '') $parts[] = ['B', 10.5, SpPdf::INK, $title];
    if ($c['sub'] !== '') $parts[] = ['BI', 9.5, [51, 65, 85], $c['sub']];
    foreach ($c['lines'] as $l) {
        $parts[] = [$l['i'] ? 'I' : '', 9.5, $l['i'] ? [71, 85, 105] : SpPdf::INK, $l['t']];
    }
    $h = 0;
    foreach ($parts as $p) {
        $pdf->SetFont('helvetica', $p[0], $p[1]);
        $h += $pdf->getStringHeight($WC, $p[3]) + 0.6;
    }
    $h = max($h, $c['shift'] ? 15 : 10) + 3;

    if ($c['day'] !== $day) {
        if ($day !== null) {
            $pdf->Ln(3);
        }
        if ($pdf->GetY() + 14 + $h > $pdf->getPageHeight() - 16) {
            $pdf->AddPage();
        }
        $pdf->dayBand(sp_pdf_day($c['day']) . ($c['group'] !== '' ? '  ·  ' . $c['group'] : ''));
        $day = $c['day'];
        $prevStart = null;
    } elseif ($pdf->GetY() + $h > $pdf->getPageHeight() - 16) {
        $pdf->AddPage();
        $pdf->dayBand(sp_pdf_day($c['day']) . ' (suite)');
    }

    $y = $pdf->GetY();
    // time column
    $pdf->SetTextColorArray(SpPdf::INK);
    $pdf->SetFont('helvetica', 'B', 11.5);
    $pdf->SetXY($X0, $y);
    $pdf->Cell(30, 5, $c['start'] === $prevStart ? '' : $c['start'], 0, 1, 'L');
    $pdf->SetFont('helvetica', '', 8.5);
    $pdf->SetTextColorArray(SpPdf::MUTED);
    $pdf->SetX($X0);
    $pdf->Cell(30, 4, $c['end'] !== '' ? 'à ' . $c['end'] . '  ·  ' . sp_duration_label($c['dur']) : '', 0, 1, 'L');
    if ($c['shift'] > 0) {
        $pdf->SetFillColorArray([255, 237, 213]);
        $pdf->RoundedRect($X0, $y + 10, 22, 4.4, 2.2, '1111', 'F');
        $pdf->SetTextColorArray(SpPdf::WARN);
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->SetXY($X0, $y + 10.4);
        $pdf->Cell(22, 3.6, 'retard +' . $c['shift'] . ' min', 0, 0, 'C');
    }
    // colour bar
    $pdf->SetFillColorArray($colour($c));
    $pdf->RoundedRect($XT, $y + 0.5, 1.4, $h - 3.5, 0.7, '1111', 'F');
    // texts
    $pdf->SetXY($XC, $y);
    foreach ($parts as $p) {
        $pdf->SetFont('helvetica', $p[0], $p[1]);
        $pdf->SetTextColorArray($p[2]);
        $pdf->SetX($XC);
        $pdf->MultiCell($WC, 0, $p[3], 0, 'L', false, 1);
        $pdf->SetY($pdf->GetY() + 0.6);
    }
    $pdf->SetY($y + $h);
    $prevStart = $c['start'];
}

$pdf->Output('programme.pdf', 'I');
