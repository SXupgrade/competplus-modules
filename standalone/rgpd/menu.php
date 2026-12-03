<?php
// RGPD — entry in Ianseo's "Modules" menu (shared key 'MODS'), in "Participants" next to the
// archer lists, and its anonymised prints in "Impressions".
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'RGPD (refus de publication)|' . $CFG->ROOT_DIR . 'Modules/Custom/rgpd/';
if (!empty($ret['PART']) && is_array($ret['PART'])) {
	$ret['PART'][] = MENU_DIVIDER;
	$ret['PART'][] = 'RGPD : refus de publication (module)|' . $CFG->ROOT_DIR . 'Modules/Custom/rgpd/';
}
if (!empty($ret['PRNT']) && is_array($ret['PRNT'])) {
	$ret['PRNT'][] = MENU_DIVIDER;
	$ret['PRNT'][] = 'Impressions RGPD (anonymisées)|' . $CFG->ROOT_DIR . 'Modules/Custom/rgpd/#impressions';
	$ret['PRNT'][] = 'Liste alphabétique RGPD|' . $CFG->ROOT_DIR . 'Modules/Custom/rgpd/print.php?r=alpha|||PrintOut';
	$ret['PRNT'][] = 'Classement qualification RGPD|' . $CFG->ROOT_DIR . 'Modules/Custom/rgpd/print.php?r=divclas|||PrintOut';
}
