<?php
// Synchro Compet+ — entry in Ianseo's "Modules" menu (shared key 'MODS').
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Synchro Compet+|' . $CFG->ROOT_DIR . 'Modules/Custom/competplus-sync/';
