<?php
/**
 * RGPD — one of Ianseo's PDF lists or results, with the archers who refuse publication
 * anonymised. Built exactly as Ianseo's own print page builds it (same data function, same
 * chunk), so it looks the same and follows the same filters (?Session=, ?Event[]=, …).
 *   print.php?r=alpha|session|country|category|divclas|qualind|rankind|divclasteam|qualteam|rankteam|medals
 */
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/VERSION.php';
require_once __DIR__ . '/lib/rgpd.php';

$rgReport = (string)($_GET['r'] ?? '');
if (!isset(RG_REPORTS[$rgReport])) {
    http_response_code(404);
    exit('Impression inconnue.');
}
switch (RG_REPORTS[$rgReport][4]) {
    case 'part': checkFullACL(AclParticipants, 'pEntries', AclReadOnly); break;
    case 'qual': checkFullACL(AclQualification, '', AclReadOnly); break;
    case 'ind': checkFullACL(AclIndividuals, '', AclReadOnly); break;
    case 'team': checkFullACL(AclTeams, '', AclReadOnly); break;
    default: checkFullACL([AclIndividuals, AclTeams], '', AclReadOnly);
}
$rgTour = rg_tour_id();
if (!$rgTour) {
    exit('Ouvrez d’abord une compétition dans Ianseo.');
}

require_once('Common/pdf/ResultPDF.inc.php');
require_once('Common/Fun_FormatText.inc.php');
require_once('Common/Lib/Obj_RankFactory.php');
require_once('Common/Lib/Fun_PrintOuts.php');
require_once('Common/Lib/ArrTargets.inc.php');
require_once('Common/OrisFunctions.php');
require_once('Common/pdf/PdfChunkLoader.php');

// MUST be called $PdfData (and $rankData for the qualification rankings): Ianseo's chunks read them
$rgHits = 0;
$PdfData = rg_reorder($rgReport, rg_redact(rg_report_data($rgReport), rg_context(rg_entries($rgTour)), $rgHits));
if (isset($PdfData->rankData)) {
    $rankData = $PdfData->rankData;
}
$pdf = new ResultPDF($PdfData->Description);
require_once(PdfChunkLoader(RG_REPORTS[$rgReport][3]));
$pdf->Output();
