<?php
// Greffe — entry in Ianseo's "Modules" menu (shared key 'MODS').
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Greffe|' . $CFG->ROOT_DIR . 'Modules/Custom/greffe/';
