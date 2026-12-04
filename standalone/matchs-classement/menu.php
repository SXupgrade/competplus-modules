<?php
// Matchs de classement — entry in Ianseo's "Modules" menu (shared key 'MODS') and in its
// "Phases finales" menus, next to Ianseo's own event pages.
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Matchs de classement|' . $CFG->ROOT_DIR . 'Modules/Custom/matchs-classement/';
foreach (['FINI', 'FINT'] as $mcKey) {
	if (!empty($ret['COMP'][$mcKey]) && is_array($ret['COMP'][$mcKey])) {
		$ret['COMP'][$mcKey][] = MENU_DIVIDER;
		$ret['COMP'][$mcKey][] = 'Matchs de classement (module)|' . $CFG->ROOT_DIR . 'Modules/Custom/matchs-classement/';
	}
}
