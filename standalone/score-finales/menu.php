<?php
// Score finales — entry in Ianseo's "Modules" menu (shared key 'MODS') and in its "Phases
// finales" menus, next to Ianseo's own score entry pages.
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Score finales|' . $CFG->ROOT_DIR . 'Modules/Custom/score-finales/';
foreach (['FINI', 'FINT'] as $sfKey) {
	if (!empty($ret['COMP'][$sfKey]) && is_array($ret['COMP'][$sfKey])) {
		$ret['COMP'][$sfKey][] = MENU_DIVIDER;
		$ret['COMP'][$sfKey][] = 'Score finales (module)|' . $CFG->ROOT_DIR . 'Modules/Custom/score-finales/';
	}
}
