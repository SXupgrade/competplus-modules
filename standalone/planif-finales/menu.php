<?php
// Planif finales — entry in Ianseo's "Modules" menu (shared key 'MODS') and in its "Phases
// finales" menus, next to Ianseo's own scheduling pages.
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Planif finales|' . $CFG->ROOT_DIR . 'Modules/Custom/planif-finales/';
foreach (['FINI', 'FINT'] as $pfKey) {
	if (!empty($ret['COMP'][$pfKey]) && is_array($ret['COMP'][$pfKey])) {
		$ret['COMP'][$pfKey][] = MENU_DIVIDER;
		$ret['COMP'][$pfKey][] = 'Planif finales (module)|' . $CFG->ROOT_DIR . 'Modules/Custom/planif-finales/';
	}
}
