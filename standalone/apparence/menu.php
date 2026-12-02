<?php
/*
 * Apparence — runs on every Ianseo page: Ianseo includes every Modules/Custom/<id>/menu.php while
 * it prints its menu bar (Common/Menu.php, PrintMenu()), so the theme's <style> printed here lands
 * at the top of the page, after Ianseo's own style sheets, and wins over them.
 * Also adds Modules ▸ Apparence.
 */
if (!defined('APP_STYLE_PRINTED')) {
	define('APP_STYLE_PRINTED', true);
	try {
		require_once __DIR__ . '/lib/theme.php';
		$AppCss = app_css(app_effective_choice());
		if ($AppCss !== '') {
			echo '<style id="ianseo-apparence">' . $AppCss . '</style>';
		}
	} catch (Throwable $AppError) {
		// The appearance must never break a page of Ianseo.
	}
}
if (empty($ret['MODS'])) {
	$ret['MODS'][] = 'Modules';
}
$ret['MODS'][] = 'Apparence|' . $CFG->ROOT_DIR . 'Modules/Custom/apparence/';
