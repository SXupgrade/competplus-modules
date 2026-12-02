<?php
// Result'Arc — entry in Ianseo's "Modules" menu (shared key 'MODS').
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Result\'Arc|' . $CFG->ROOT_DIR . 'Modules/Custom/resultarc/';
