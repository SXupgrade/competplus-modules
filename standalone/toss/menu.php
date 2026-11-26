<?php
// Tirage au sort — entry in Ianseo's "Modules" menu (shared key 'MODS').
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Tirage au sort|' . $CFG->ROOT_DIR . 'Modules/Custom/toss/';
