<?php
// Contrôle des feuilles — entry in Ianseo's "Modules" menu (shared key 'MODS').
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Contrôle des feuilles de marque|' . $CFG->ROOT_DIR . 'Modules/Custom/check-scorecard/';
