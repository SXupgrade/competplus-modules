<?php
// Placement des poules — entry in Ianseo's "Modules" menu (shared key 'MODS') and, when the
// competition has round robins, in Ianseo's own "Matchs de Poules" menu next to its group tools.
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Placement des poules|' . $CFG->ROOT_DIR . 'Modules/Custom/rr-placement/';
if (!empty($_SESSION['HasRobin']) && !empty($ret['ROBIN']) && is_array($ret['ROBIN'])) {
	$ret['ROBIN'][] = MENU_DIVIDER;
	$ret['ROBIN'][] = 'Placement des poules (manuel)|' . $CFG->ROOT_DIR . 'Modules/Custom/rr-placement/';
}
