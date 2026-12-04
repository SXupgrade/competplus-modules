<?php
/**
 * Smart FOP — the field of play as a modern PDF, one day per page (landscape beyond 24 targets),
 * from the same sources as Ianseo's own "Aménagement du terrain". print.php[?day=YYYY-MM-DD]
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/fop.php';
require_once __DIR__ . '/lib/pdf.php';

checkFullACL(AclCompetition, 'cSchedule', AclReadOnly);
$tid = fp_tour_id();
if (!$tid) {
    exit('Ouvrez d’abord une compétition dans Ianseo.');
}
$only = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['day'] ?? '')) ? (string)$_GET['day'] : '';
$all = fp_blocks($tid);
[$F1, $F2] = fp_field($tid, $all);
$N = $F2 - $F1 + 1;
$byDay = [];
foreach ($all as $b) {
    if ($only === '' || $b['day'] === $only) {
        $byDay[$b['day']][] = $b;
    }
}

$pdf = new FpPdf('Aménagement du terrain', fp_tournament($tid), $N > 24 ? 'L' : 'P');
const FP_PALETTE = [
    [[219, 234, 254], [30, 64, 175]], [[252, 231, 243], [157, 23, 77]], [[220, 252, 231], [22, 101, 52]],
    [[254, 243, 199], [146, 64, 14]], [[237, 233, 254], [91, 33, 182]], [[207, 250, 254], [14, 116, 144]],
    [[255, 228, 230], [159, 18, 57]], [[236, 252, 203], [63, 98, 18]], [[255, 237, 213], [154, 52, 18]],
];

/** Text shrunk to fit a width (down to 5 pt), then cut. */
function fp_fit(TCPDF $pdf, string $s, float $w, float $size, string $style = ''): array
{
    for ($sz = $size; $sz >= 5; $sz -= 0.5) {
        $pdf->SetFont('helvetica', $style, $sz);
        if ($pdf->GetStringWidth($s) <= $w) {
            return [$s, $sz];
        }
    }
    while (mb_strlen($s) > 1 && $pdf->GetStringWidth($s . '…') > $w) {
        $s = mb_substr($s, 0, -1);
    }
    return [$s . '…', 5];
}

function fp_face_icon(TCPDF $pdf, float $x, float $y, float $r, string $face): void
{
    $tri = stripos($face, 'tri') !== false;
    $rings = [[255, 255, 255], [20, 33, 61], [0, 163, 209], [237, 41, 57], [249, 225, 30]];
    if ($tri) {
        foreach ([-1, 0, 1] as $k) {
            foreach ([[0, 163, 209], [237, 41, 57], [249, 225, 30]] as $i => $c) {
                $pdf->SetFillColorArray($c);
                $pdf->Circle($x, $y + $k * $r * 0.7, $r * 0.33 * (1 - $i * 0.33), 0, 360, 'F');
            }
        }
        return;
    }
    foreach ($rings as $i => $c) {
        $pdf->SetFillColorArray($c);
        $pdf->SetDrawColorArray([148, 163, 184]);
        $pdf->Circle($x, $y, $r * (1 - $i * 0.2), 0, 360, $i ? 'F' : 'DF');
    }
}

if (!$byDay) {
    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'I', 11);
    $pdf->SetTextColorArray(FpPdf::MUTED);
    $pdf->Cell(0, 10, 'Rien n’est placé sur le terrain.', 0, 1, 'C');
}

foreach ($byDay as $day => $blocks) {
    $pdf->AddPage();
    $pdf->dayBand(fp_pdf_day($day));
    $W = $pdf->getPageWidth();
    $L = 44;
    $X = 14 + $L;
    $cw = ($W - 14 - $X) / $N;
    $colors = [];
    $colour = function (array $z, string $kind) use (&$colors) {
        $k = $kind === 'finals' || $kind === 'finwarm' ? 'F|' . $z['label'] : $z['label'] . '|' . $z['dist'];
        if (!isset($colors[$k])) {
            $colors[$k] = FP_PALETTE[count($colors) % count(FP_PALETTE)];
        }
        return $colors[$k];
    };
    foreach ($blocks as $b) {
        $hasPos = $b['kind'] === 'session' && $b['ath'] > 0;
        $gridH = 4.5 + 4.5 + 7.5 + ($hasPos ? 3.6 : 0) + 4.6;
        // label column height
        $pdf->SetFont('helvetica', '', 7.5);
        $lh = 10 + 4;
        foreach ($b['lines'] as $l) {
            $lh += $pdf->getStringHeight($L - 4, $l);
        }
        $h = max($gridH, $lh) + 4;
        if ($pdf->GetY() + $h > $pdf->getPageHeight() - 16) {
            $pdf->AddPage();
            $pdf->dayBand(fp_pdf_day($day) . ' (suite)');
        }
        $y = $pdf->GetY();
        $pdf->SetDrawColorArray(FpPdf::LINE);
        $pdf->SetLineStyle(['width' => 0.2, 'dash' => 0, 'color' => FpPdf::LINE]);
        $pdf->Line(14, $y - 1.5, $W - 14, $y - 1.5);

        // label column
        $pdf->SetTextColorArray(FpPdf::INK);
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetXY(14, $y);
        $pdf->Cell($L - 3, 5, $b['start'] . ($b['end'] ? '–' . $b['end'] : ''), 0, 1, 'L');
        $pdf->SetFont('helvetica', 'B', 8.5);
        $pdf->SetX(14);
        $pdf->MultiCell($L - 4, 0, $b['title'], 0, 'L', false, 1);
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetTextColorArray(FpPdf::MUTED);
        foreach ($b['lines'] as $l) {
            $pdf->SetX(14);
            $pdf->MultiCell($L - 4, 0, $l, 0, 'L', false, 1);
        }

        // target numbers
        $yy = $y;
        $pdf->SetFont('helvetica', 'B', 6.5);
        for ($t = $F1; $t <= $F2; $t++) {
            $x = $X + ($t - $F1) * $cw;
            $pdf->SetFillColorArray([241, 245, 249]);
            $pdf->RoundedRect($x + 0.3, $yy, $cw - 0.6, 3.8, 0.8, '1111', 'F');
            $pdf->SetTextColorArray(FpPdf::MUTED);
            $pdf->SetXY($x, $yy + 0.2);
            $pdf->Cell($cw, 3.4, (string)$t, 0, 0, 'C');
        }
        $yy += 4.5;
        // distances: consecutive zones with the same distance share one line
        $segs = [];
        foreach ($b['zones'] as $z) {
            $last = count($segs) - 1;
            if ($last >= 0 && $segs[$last]['dist'] === $z['dist'] && $segs[$last]['to'] + 1 === $z['from']) {
                $segs[$last]['to'] = $z['to'];
            } else {
                $segs[] = ['from' => $z['from'], 'to' => $z['to'], 'dist' => $z['dist']];
            }
        }
        foreach ($segs as $s) {
            if ($s['dist'] === '') continue;
            $x = $X + ($s['from'] - $F1) * $cw;
            $w = ($s['to'] - $s['from'] + 1) * $cw;
            $pdf->SetLineStyle(['width' => 0.35, 'dash' => 0, 'color' => [148, 163, 184]]);
            $pdf->Line($x + 1, $yy + 3.6, $x + $w - 1, $yy + 3.6);
            [$txt, $sz] = fp_fit($pdf, $s['dist'], $w - 2, 8, 'B');
            $pdf->SetTextColorArray(FpPdf::INK);
            $pdf->SetXY($x, $yy);
            $pdf->Cell($w, 3.4, $txt, 0, 0, 'C');
        }
        $yy += 4.5;
        // bands
        foreach ($b['zones'] as $z) {
            if ($z['from'] < $F1 || $z['to'] > $F2) continue;
            [$fill, $ink] = $colour($z, $b['kind']);
            $x = $X + ($z['from'] - $F1) * $cw + 0.4;
            $w = ($z['to'] - $z['from'] + 1) * $cw - 0.8;
            $light = in_array($b['kind'], ['warm', 'train', 'finwarm'], true);
            $pdf->SetFillColorArray($light ? [248, 250, 252] : $fill);
            $pdf->SetLineStyle(['width' => 0.35, 'dash' => $light ? '1.2,0.8' : 0, 'color' => $ink]);
            $pdf->RoundedRect($x, $yy, $w, 6.6, 1.4, '1111', 'DF');
            $label = $z['label'] !== '' ? $z['label'] : $b['title'];
            if (!empty($z['phase'])) $label .= ' · ' . $z['phase'];
            [$txt, $sz] = fp_fit($pdf, $label, $w - 2, 8, 'B');
            $pdf->SetTextColorArray($ink);
            $pdf->SetXY($x, $yy + 1.4);
            $pdf->Cell($w, 3.8, $txt, 0, 0, 'C');
        }
        $pdf->SetLineStyle(['width' => 0.2, 'dash' => 0]);
        $yy += 7.5;
        // places A-B-C-D, grey when an archer is placed
        if ($hasPos) {
            foreach ($b['zones'] as $z) {
                for ($t = max($F1, $z['from']); $t <= min($F2, $z['to']); $t++) {
                    $x = $X + ($t - $F1) * $cw;
                    $bw = min(2.2, ($cw - 1.2) / $b['ath'] - 0.3);
                    $x0 = $x + ($cw - ($bw + 0.3) * $b['ath']) / 2;
                    for ($k = 0; $k < $b['ath']; $k++) {
                        $on = in_array(chr(65 + $k), $b['occ'][$t] ?? [], true);
                        $pdf->SetFillColorArray($on ? [100, 116, 139] : [255, 255, 255]);
                        $pdf->SetDrawColorArray([148, 163, 184]);
                        $pdf->Rect($x0 + $k * ($bw + 0.3), $yy + 0.3, $bw, 2.4, 'DF');
                    }
                }
            }
            $yy += 3.6;
        }
        // faces
        foreach ($b['zones'] as $z) {
            if ($z['face'] === '' || $z['from'] < $F1 || $z['to'] > $F2) continue;
            $x = $X + ($z['from'] - $F1) * $cw;
            $w = ($z['to'] - $z['from'] + 1) * $cw;
            fp_face_icon($pdf, $x + 2.4, $yy + 2, 1.6, $z['face']);
            [$txt, $sz] = fp_fit($pdf, $z['face'], $w - 6, 7);
            $pdf->SetTextColorArray([51, 65, 85]);
            $pdf->SetXY($x + 4.6, $yy + 0.3);
            $pdf->Cell($w - 5, 3.4, $txt, 0, 0, 'L');
        }
        $pdf->SetY($y + $h);
    }
}

$pdf->Output('amenagement-terrain.pdf', 'I');
