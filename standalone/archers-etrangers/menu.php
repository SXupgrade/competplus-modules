<?php
// Archers étrangers — entry in Ianseo's "Modules" menu (shared key 'MODS') and in its
// "Participants" menu, next to the archer lists.
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Archers étrangers|' . $CFG->ROOT_DIR . 'Modules/Custom/archers-etrangers/';
if (!empty($ret['PART']) && is_array($ret['PART'])) {
	$ret['PART'][] = MENU_DIVIDER;
	$ret['PART'][] = 'Archers étrangers (module)|' . $CFG->ROOT_DIR . 'Modules/Custom/archers-etrangers/';
}
