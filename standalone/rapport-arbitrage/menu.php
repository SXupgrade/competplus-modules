<?php
/*
 * Rapport d'arbitrage — sub-menu of Ianseo's Competition menu, placed right after Ianseo's own
 * "Final report" sub-menu (same level). Ianseo includes every Modules/Custom/<id>/menu.php from
 * inside get_which_menu($on) / get_which_run_menu($on), after the Competition menu is built.
 * Same right as Ianseo's final report: Competition › cFinalReport.
 */
if (!empty($on) && !empty($ret['COMP']) && function_exists('actualACL') && function_exists('subFeatureAcl')) {
	$RarAcl = actualACL();
	$RarLevel = subFeatureAcl($RarAcl, AclCompetition, 'cFinalReport');
	if ($RarLevel >= AclReadOnly) {
		$RarUrl = $CFG->ROOT_DIR . 'Modules/Custom/rapport-arbitrage/';
		$RarMenu = ['Rapport d\'arbitrage FFTA'];
		$RarMenu[] = ($RarLevel == AclReadWrite ? 'Remplir le rapport d\'arbitrage' : 'Voir le rapport d\'arbitrage') . '|' . $RarUrl;
		$RarMenu[] = 'Imprimer le rapport d\'arbitrage|' . $RarUrl . 'export.php|||PrintOut';
		$RarMenu[] = 'Imprimer le formulaire vierge|' . $RarUrl . 'export.php?blank=1|||PrintOut';
		// Rebuild the Competition menu with ours right after Ianseo's "Final report" ('REPT').
		$RarComp = [];
		$RarDone = false;
		foreach ($ret['COMP'] as $RarKey => $RarItem) {
			if (is_int($RarKey)) {
				$RarComp[] = $RarItem;
			} else {
				$RarComp[$RarKey] = $RarItem;
			}
			if ($RarKey === 'REPT') {
				$RarComp['RAPARB'] = $RarMenu;
				$RarDone = true;
			}
		}
		if (!$RarDone) {
			$RarComp['RAPARB'] = $RarMenu;
		}
		$ret['COMP'] = $RarComp;
	}
}
