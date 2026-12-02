<?php
/**
 * Rapport d'arbitrage — the FFTA form as a PDF, filled in with the saved answers (and, for a field
 * never answered, what Ianseo already knows), or blank (?blank=1) to fill in by hand.
 * Layout of the FFTA templates (Règlements sportifs et arbitrage, annexe 2), in Ianseo's printout style.
 */
define('RAR_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/rapport.php';
require_once 'Common/pdf/ResultPDF.inc.php';

CheckTourSession(true);
checkFullACL(AclCompetition, 'cFinalReport', AclReadOnly);
$tid = rar_tour_id();
rar_install_questions();
$blank = !empty($_GET['blank']);
$tour = rar_tournament($tid);
$form = rar_form_of($tour);
$questions = rar_questions($form);
$answers = $blank ? [] : rar_answers($tid);
$prefill = $blank ? [] : rar_prefill($tid);

$byId = [];
foreach ($questions as $q) {
    $byId[$q['id']] = $q;
}
/** Answer as printed text ('' when blank). */
$val = function (string $id) use ($byId, $answers, $prefill): string {
    $q = $byId[$id] ?? null;
    if (!$q) {
        return '';
    }
    $v = array_key_exists($id, $answers) ? $answers[$id] : (!empty($q['prefill']) ? (string)($prefill[$q['prefill']] ?? '') : '');
    if (($q['ui'] ?? '') === 'date' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
        return "$m[3]/$m[2]/$m[1]";
    }
    if ($q['type'] === 2) {
        return $v === '1' ? 'OUI' : ($v === '0' ? 'NON' : '');
    }
    return str_replace('|', ', ', $v);
};
$raw = fn(string $id): string => (string)($answers[$id] ?? '');

$pdf = new ResultPDF(rar_form_title($form));
// ResultPDF opens the first page itself.
$W = 190;
$L = 10;
$pdf->SetFont($pdf->FontStd, 'B', 9);
$pdf->Cell(0, 5, 'COMMISSION NATIONALE DES ARBITRES — RAPPORT D’ARBITRAGE D’UNE COMPÉTITION', 0, 1, 'C');
$pdf->SetFont($pdf->FontStd, '', 7);
$pdf->Cell(0, 4, '(À adresser au PCRA du lieu de la compétition dans les 48 h)', 0, 1, 'C');
$pdf->Ln(1);

/** One choice among several, printed as boxes (X in the chosen one). */
$boxes = function (string $label, string $id) use ($pdf, $byId, $raw) {
    $q = $byId[$id] ?? null;
    if (!$q) {
        return;
    }
    $chosen = $q['type'] === 4 ? explode('|', $raw($id)) : [$raw($id)];
    $pdf->SetFont($pdf->FontStd, 'B', 8.5);
    $pdf->Cell($pdf->GetStringWidth($label) + 3, 5, $label, 0, 0, 'L');
    $pdf->SetFont($pdf->FontStd, '', 8.5);
    $indent = $pdf->GetX();
    foreach (explode('|', $q['options']) as $o) {
        $w = $pdf->GetStringWidth($o) + 4;
        if ($pdf->GetX() + 4 + $w > 200) { // wrap under the first box
            $pdf->Ln(6);
            $pdf->SetX($indent);
        }
        $pdf->Cell(4, 4, in_array($o, $chosen, true) ? 'X' : '', 1, 0, 'C');
        $pdf->Cell($w, 5, ' ' . $o, 0, 0, 'L');
    }
    $pdf->Ln(6);
};
/** "Label : value" on a line, with a dotted rule when empty. */
$line = function (array $pairs) use ($pdf, $val, $byId, $W) {
    $each = $W / count($pairs);
    foreach ($pairs as [$label, $id]) {
        $pdf->SetFont($pdf->FontStd, 'B', 8.5);
        $lw = $pdf->GetStringWidth($label . ' : ') + 1;
        $pdf->Cell($lw, 5.5, $label . ' : ', 0, 0, 'L');
        $pdf->SetFont($pdf->FontStd, '', 8.5);
        $v = $val($id);
        $pdf->Cell($each - $lw, 5.5, $v === '' ? '' : mb_substr($v, 0, 90), 'B', 0, 'L');
    }
    $pdf->Ln(6.5);
};
$yesNo = function (string $label, string $id) use ($pdf, $raw) {
    $v = $raw($id);
    $pdf->SetFont($pdf->FontStd, 'B', 8.5);
    $pdf->Cell($pdf->GetStringWidth($label) + 3, 5, $label, 0, 0, 'L');
    $pdf->SetFont($pdf->FontStd, '', 8.5);
    foreach (['1' => 'OUI', '0' => 'NON'] as $k => $t) {
        $pdf->Cell(4, 4, $v === (string)$k ? 'X' : '', 1, 0, 'C');
        $pdf->Cell(11, 5, ' ' . $t, 0, 0, 'L');
    }
};
$title = function (string $t) use ($pdf) {
    if (!$pdf->SamePage(14)) {
        $pdf->AddPage();
    }
    $pdf->Ln(1);
    $pdf->SetFont($pdf->FontStd, 'B', 9.5);
    $pdf->SetFillColor(231, 238, 249);
    $pdf->Cell(0, 6, $t, 0, 1, 'L', 1);
    $pdf->Ln(1);
};

// ── Header ───────────────────────────────────────────────────────────────────
$boxes('Niveau du concours :', $form === 'run' ? 'FA02' : 'FA01');
$line([['Concours du', 'FA03'], ['au', 'FA04'], ['Dépt', 'FA05'], ['Comité régional', 'FA06']]);
$line([['Club organisateur', 'FA07'], ['N° Agrément', 'FA08']]);
$line([['Arbitre responsable', 'FA09']]);
$line([['Adjoints', 'FA10']]);
$line([['Stagiaires', 'FA11']]);
if ($form === 'target') {
    $line([['Type de concours', 'FA12']]);
    $line([['Conditions atmosphériques', 'FA15'], ['Hauteur des centres des blasons (cm)', 'FA16']]);
    $line([['Nombre de cibles', 'FA17'], ['Départs', 'FA18'], ['Participants', 'FA19']]);
    $line([['Blasons utilisés', 'FA20']]);
} elseif ($form === 'field') {
    $line([['Inspection du parcours le', 'FA13'], ['par', 'FA14']]);
    $line([['Conditions atmosphériques', 'FA15'], ['Nombre de participants', 'FA19']]);
} else {
    $line([['Conditions atmosphériques', 'FA15']]);
    $line([['Nombre de cibles', 'FA17'], ['Nombre de participants', 'FA19']]);
}

// ── Jury ─────────────────────────────────────────────────────────────────────
$title('Jury d’appel');
$line([['Président', 'FB01']]);
$line([['Membres', 'FB02']]);
$line([['Suppléants', 'FB03']]);
if ($form !== 'run') {
    $yesNo('Distinctions internationales :', 'FB04');
    $pdf->SetFont($pdf->FontStd, 'I', 7);
    $pdf->Cell(0, 5, '(envoyer la demande dans les 48 h)', 0, 1, 'L');
}

// ── Form-specific block ──────────────────────────────────────────────────────
if ($form === 'target') {
    $title('Terrain');
    $y = $pdf->GetY();
    $pdf->SetFont($pdf->FontStd, 'B', 8);
    $pdf->Cell(25, 5, 'Distance', 1, 0, 'L');
    $pdf->Cell(30, 5, 'Mesure', 1, 1, 'L');
    $pdf->SetFont($pdf->FontStd, '', 8);
    for ($i = 1; $i <= 8; $i++) {
        $id = sprintf('FC%02d', $i);
        $pdf->Cell(25, 5, $byId[$id]['short'] ?? '', 1, 0, 'L');
        $pdf->Cell(30, 5, $val($id), 1, 1, 'L');
    }
    $pdf->SetXY($L + 62, $y);
    $pdf->SetFont($pdf->FontStd, 'B', 8);
    $pdf->Cell(65, 5, 'Couloirs et lignes', 1, 2, 'L');
    $pdf->SetFont($pdf->FontStd, '', 8);
    for ($i = 11; $i <= 17; $i++) {
        $id = sprintf('FC%02d', $i);
        $pdf->SetX($L + 62);
        $pdf->Cell(35, 5, $byId[$id]['short'] ?? '', 1, 0, 'L');
        $pdf->Cell(30, 5, $val($id), 1, 1, 'L');
    }
    $pdf->SetY($y + 46);
} elseif ($form === 'field') {
    $title('Format de l’épreuve');
    $boxes('Campagne :', 'FD01');
    $line([['3D : 24 cibles – nombre de départs', 'FD02']]);
    $yesNo('3D : finales', 'FD03');
    $pdf->Ln(6);
    $boxes('Nature :', 'FD04');
    $line([['Nature (2x le même parcours) : changement blasons/distances pour le 2e tir', 'FD05']]);
} else {
    $title('Run Archery');
    $boxes('Épreuves :', 'FE01');
    $line([['Nombre de départs', 'FE02'], ['Nombre de spotters', 'FE03']]);
    $line([['Nombre de commissaires de course', 'FE04'], ['Nombre de chronométreurs', 'FE05']]);
}

// ── Points to check: two columns, ✓ / ✗ / N/A ──────────────────────────────
$title('Points à contrôler');
$rows = [];
foreach ($questions as $q) {
    if ($q['type'] === -1 && preg_match('/^F[F-T]$/', $q['id'])) {
        $rows[] = ['h', mb_strtoupper($q['question'])];
    } elseif (($q['ui'] ?? '') === 'check') {
        $rows[] = ['q', $q['question'], $raw($q['id'])];
    }
}
$half = (int)ceil(count($rows) / 2);
$cols = [array_slice($rows, 0, $half), array_slice($rows, $half)];
$colW = 93;
$printHead = function () use ($pdf, $colW, $L) {
    foreach ([0, 1] as $c) {
        $pdf->SetX($L + $c * ($colW + 4));
        $pdf->SetFont($pdf->FontStd, 'B', 7.5);
        $pdf->Cell($colW - 30, 4.5, 'Points à contrôler', 1, 0, 'L');
        $pdf->Cell(10, 4.5, 'OK', 1, 0, 'C');
        $pdf->Cell(10, 4.5, 'Non', 1, 0, 'C');
        $pdf->Cell(10, 4.5, 'N/A', 1, 0, 'C');
    }
    $pdf->Ln(4.5);
};
$printHead();
for ($i = 0; $i < $half; $i++) {
    if (!$pdf->SamePage(4.5)) {
        $pdf->AddPage();
        $printHead();
    }
    foreach ([0, 1] as $c) {
        $r = $cols[$c][$i] ?? null;
        $pdf->SetX($L + $c * ($colW + 4));
        if (!$r) {
            continue;
        }
        if ($r[0] === 'h') {
            $pdf->SetFont($pdf->FontStd, 'B', 7.5);
            $pdf->SetFillColor(243, 246, 251);
            $pdf->Cell($colW, 4.5, $r[1], 1, 0, 'L', 1);
            continue;
        }
        $pdf->SetFont($pdf->FontStd, '', 7.5);
        $pdf->Cell($colW - 30, 4.5, $r[1], 1, 0, 'L');
        $pdf->SetFont($pdf->FontStd, 'B', 8);
        foreach (['Conforme', 'Non conforme', 'N/A'] as $o) {
            $pdf->Cell(10, 4.5, $r[2] === $o ? 'X' : '', 1, 0, 'C');
        }
    }
    $pdf->Ln(4.5);
}
$pdf->Ln(2);

// ── Records and schedule ─────────────────────────────────────────────────────
$title('Records et horaires des tirs');
if ($form !== 'run') {
    $yesNo('Records / meilleures performances :', 'FU01');
    $pdf->SetFont($pdf->FontStd, 'I', 7);
    $pdf->Cell(0, 5, '(envoyer le formulaire à la FFTA)', 0, 1, 'L');
}
$line([['Entraînement (minutes)', 'FU02']]);
if ($form === 'target') {
    $yesNo('Volées d’essai :', 'FU03');
    $pdf->Ln(7);
    $pdf->SetFont($pdf->FontStd, 'B', 8);
    $pdf->Cell(40, 5, 'Départs', 1, 0, 'L');
    for ($d = 1; $d <= 4; $d++) {
        $pdf->Cell(25, 5, (string)$d, 1, 0, 'C');
    }
    $pdf->Ln();
    $n = 10;
    foreach (['Début des tirs', 'Fin des tirs', 'Finales', 'Fin', 'Podiums'] as $row) {
        $pdf->SetFont($pdf->FontStd, 'B', 8);
        $pdf->Cell(40, 5.5, $row, 1, 0, 'L');
        $pdf->SetFont($pdf->FontStd, '', 8);
        for ($d = 1; $d <= 4; $d++) {
            $pdf->Cell(25, 5.5, $val(sprintf('FU%02d', $n++)), 1, 0, 'C');
        }
        $pdf->Ln();
    }
    $pdf->Ln(2);
} else {
    $line([['Début des tirs', 'FU40'], ['Pause repas', 'FU41'], ['Fin des tirs', 'FU42']]);
    $line([['Finales', 'FU43'], ['Fin', 'FU44'], ['Podium', 'FU45']]);
}
$yesNo('Antenne médicale :', 'FV01');
if ($form === 'target') {
    $pdf->Cell(8, 5, '', 0, 0);
    $boxes('Éclairage :', 'FV02');
} else {
    $pdf->Ln(7);
}

// ── Observations ─────────────────────────────────────────────────────────────
foreach (['FW01' => 'Détaillez les problèmes rencontrés ci-dessus', 'FW02' => $form === 'target' ? 'Problèmes ayant perturbé le concours' : 'Problèmes rencontrés durant le concours',
    'FW03' => 'Problèmes rencontrés avec les arbitres', 'FW04' => 'Points positifs pour le club', 'FW05' => 'Points à améliorer pour le club'] as $id => $label) {
    $text = $val($id);
    $h = $text === '' ? 24 : 0;
    if (!$pdf->SamePage(max(16, $h + 8))) {
        $pdf->AddPage();
    }
    $pdf->SetFont($pdf->FontStd, 'B', 8.5);
    $pdf->Cell(0, 5.5, $label . ' :', 0, 1, 'L');
    $pdf->SetFont($pdf->FontStd, '', 8.5);
    if ($text === '') {
        for ($i = 0; $i < 4; $i++) {
            $pdf->Cell(0, 6, '', 'B', 1);
        }
    } else {
        $pdf->MultiCell(0, 4.5, $text, 0, 'L');
    }
    $pdf->Ln(2);
}

// ── Closing ──────────────────────────────────────────────────────────────────
if (!$pdf->SamePage(40)) {
    $pdf->AddPage();
}
$pdf->SetFont($pdf->FontStd, 'B', 8.5);
$pdf->Cell(0, 5, 'Résultats :', 0, 1, 'L');
$pdf->SetFont($pdf->FontStd, 'I', 8);
$pdf->MultiCell(0, 4, 'S’assurer que le club transmet par voie dématérialisée les résultats à la FFTA. Faire attention que tous les noms des arbitres soient présents dans le logiciel et qu’ils soient transmis en même temps que les résultats.', 0, 'L');
$yesNo('Vérifié :', 'FX01');
$pdf->Ln(8);
$line([['Fait à', 'FX02'], ['Le', 'FX03']]);
$pdf->SetFont($pdf->FontStd, 'B', 8.5);
$pdf->Cell(0, 6, 'Signature :', 0, 1, 'L');

$code = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$tour['ToCode']) ?: 'competition';
$pdf->Output('rapport-arbitrage-' . $code . ($blank ? '-vierge' : '') . '.pdf', 'I');
