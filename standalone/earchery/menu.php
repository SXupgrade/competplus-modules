<?php
// eArchery — entry in Ianseo's "Modules" menu (shared key 'MODS').
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'eArchery — le jeu|' . $CFG->ROOT_DIR . 'Modules/Custom/earchery/';
