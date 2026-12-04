<?php
// Smart planning — entry in Ianseo's "Modules" menu (shared key 'MODS') and in "Compétition",
// next to Ianseo's own "Programmation".
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Smart planning|' . $CFG->ROOT_DIR . 'Modules/Custom/smart-planning/';
if (!empty($ret['COMP']) && is_array($ret['COMP'])) {
	$ret['COMP'][] = 'Smart planning (module)|' . $CFG->ROOT_DIR . 'Modules/Custom/smart-planning/';
}
