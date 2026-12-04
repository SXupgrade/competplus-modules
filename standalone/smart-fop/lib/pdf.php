<?php
/**
 * Smart FOP — the modern printout: TCPDF (shipped with Ianseo), A4, a light header with the
 * competition's own logos (TV/Photos/<code>-ToLeft.jpg / -ToRight.jpg, as Ianseo's printouts use),
 * day bands, and one block per thing on the field at a given time.
 */
require_once 'Common/tcpdf/tcpdf.php';

class FpPdf extends TCPDF
{
    public string $docTitle = '';
    public array $tour = [];
    public array $logos = ['left' => '', 'right' => ''];

    public const INK = [20, 33, 61];
    public const MUTED = [91, 107, 130];
    public const LINE = [223, 229, 238];
    public const ACCENT = [37, 99, 235];
    public const SOFT = [232, 239, 255];
    public const WARN = [194, 65, 12];

    public function __construct(string $title, array $tour, string $orientation = 'P')
    {
        parent::__construct($orientation, 'mm', 'A4', true, 'UTF-8', false);
        global $CFG;
        $this->docTitle = $title;
        $this->tour = $tour;
        $code = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($tour['code'] ?? ''));
        foreach (['left' => 'ToLeft', 'right' => 'ToRight'] as $k => $f) {
            $p = ($CFG->DOCUMENT_PATH ?? '') . 'TV/Photos/' . $code . '-' . $f . '.jpg';
            if ($code !== '' && is_file($p)) {
                $this->logos[$k] = $p;
            }
        }
        $this->SetCreator('Compet+ · Smart FOP');
        $this->SetTitle($title . ' — ' . ($tour['name'] ?? ''));
        $this->SetMargins(14, 32, 14);
        $this->SetHeaderMargin(8);
        $this->SetFooterMargin(10);
        $this->SetAutoPageBreak(true, 16);
        $this->SetFont('helvetica', '', 10);
        $this->setCellPaddings(0, 0, 0, 0);
    }

    public function Header()
    {
        $w = $this->getPageWidth();
        $x = 14;
        if ($this->logos['left']) {
            $this->Image($this->logos['left'], 14, 8, 0, 16, '', '', '', true, 150);
            $x = 14 + 20;
        }
        if ($this->logos['right']) {
            $this->Image($this->logos['right'], $w - 14 - 30, 8, 30, 16, '', '', '', true, 150, '', false, false, 0, 'RM');
        }
        $this->SetTextColorArray(self::INK);
        $this->SetFont('helvetica', 'B', 13);
        $this->SetXY($x, 9);
        $this->Cell($w - $x - 50, 6, (string)($this->tour['name'] ?? ''), 0, 1, 'L');
        $this->SetFont('helvetica', '', 9);
        $this->SetTextColorArray(self::MUTED);
        $this->SetX($x);
        $this->Cell($w - $x - 50, 5, trim(($this->tour['where'] ?? '') . '  ·  ' . fp_pdf_dates($this->tour), ' ·'), 0, 1, 'L');
        $this->SetFont('helvetica', 'B', 9);
        $this->SetTextColorArray(self::ACCENT);
        $this->SetX($x);
        $this->Cell(0, 5, mb_strtoupper($this->docTitle), 0, 1, 'L');
        $this->SetDrawColorArray(self::ACCENT);
        $this->SetLineWidth(0.6);
        $this->Line(14, 27, $w - 14, 27);
    }

    public function Footer()
    {
        $this->SetY(-11);
        $this->SetFont('helvetica', '', 7.5);
        $this->SetTextColorArray(self::MUTED);
        $this->SetDrawColorArray(self::LINE);
        $this->SetLineWidth(0.2);
        $this->Line(14, $this->GetY() - 1, $this->getPageWidth() - 14, $this->GetY() - 1);
        $this->Cell(0, 4, 'Édité le ' . date('d/m/Y à H:i'), 0, 0, 'L');
        $this->Cell(0, 4, 'Page ' . $this->getAliasNumPage() . ' / ' . $this->getAliasNbPages(), 0, 0, 'R');
    }

    /** A rounded day band. */
    public function dayBand(string $label): void
    {
        $y = $this->GetY();
        $this->SetFillColorArray(self::SOFT);
        $this->RoundedRect(14, $y, $this->getPageWidth() - 28, 8, 2, '1111', 'F');
        $this->SetTextColorArray(self::ACCENT);
        $this->SetFont('helvetica', 'B', 11);
        $this->SetXY(18, $y + 1.5);
        $this->Cell(0, 5, $label, 0, 1, 'L');
        $this->SetY($y + 11);
    }
}

function fp_pdf_dates(array $tour): string
{
    $f = (string)($tour['from'] ?? '');
    $t = (string)($tour['to'] ?? '');
    if ($f < '0001-01-01') {
        return '';
    }
    return ($t > $f) ? fp_pdf_day($f, false) . ' – ' . fp_pdf_day($t, false) : fp_pdf_day($f, false);
}

/** "2026-11-29" → "Dimanche 29 novembre 2026". */
function fp_pdf_day(string $d, bool $weekday = true): string
{
    $ts = strtotime($d);
    if (!$ts) {
        return $d;
    }
    $days = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $s = (int)date('j', $ts) . ' ' . $months[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts);
    return $weekday ? ucfirst($days[(int)date('w', $ts)]) . ' ' . $s : $s;
}
