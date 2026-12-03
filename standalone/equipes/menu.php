<?php
// Équipes — entry in Ianseo's "Modules" menu (shared key 'MODS'), in its "Participants" menu next to
// its own team tools, and the two team printouts in its "Impressions" menu.
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Équipes|' . $CFG->ROOT_DIR . 'Modules/Custom/equipes/';
if (!empty($ret['PART']) && is_array($ret['PART'])) {
	$ret['PART'][] = MENU_DIVIDER;
	$ret['PART'][] = 'Équipes (module)|' . $CFG->ROOT_DIR . 'Modules/Custom/equipes/';
}
if (!empty($ret['PRNT']) && is_array($ret['PRNT'])) {
	$ret['PRNT'][] = MENU_DIVIDER;
	$ret['PRNT'][] = 'Liste des équipes (module)|' . $CFG->ROOT_DIR . 'Modules/Custom/equipes/export.php?type=list|||PrintOut';
	$ret['PRNT'][] = 'Classement des équipes (module)|' . $CFG->ROOT_DIR . 'Modules/Custom/equipes/export.php?type=ranking|||PrintOut';
}
