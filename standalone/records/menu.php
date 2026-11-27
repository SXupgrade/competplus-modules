<?php
// Records — entry in Ianseo's "Modules" menu (shared key 'MODS').
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Records|' . $CFG->ROOT_DIR . 'Modules/Custom/records/';
