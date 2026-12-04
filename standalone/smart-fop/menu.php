<?php
// Smart FOP — entry in Ianseo's "Modules" menu (shared key 'MODS') and in "Compétition",
// next to Ianseo's own "Programmation" (Aménagement du terrain).
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Smart FOP|' . $CFG->ROOT_DIR . 'Modules/Custom/smart-fop/';
if (!empty($ret['COMP']) && is_array($ret['COMP'])) {
	$ret['COMP'][] = 'Smart FOP (module)|' . $CFG->ROOT_DIR . 'Modules/Custom/smart-fop/';
}
