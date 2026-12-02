<?php
/*
 * Result'Anseo — its own entry in Ianseo's menu bar, with the module's screens as sub-menus, grouped
 * like the module's left menu. Ianseo includes every Modules/Custom/<id>/menu.php from inside
 * get_which_menu($on); $on is true when a competition is open. Each screen opens with ?v=<screen>.
 * Entries marked ↗ open Ianseo's own screen.
 */
$RaUrl = $CFG->ROOT_DIR . 'Modules/Custom/resultanseo/';
$RaView = function ($view) use ($RaUrl) {
	return $RaUrl . 'index.php?v=' . $view;
};
$ret['RESULTANSEO'][] = 'Result\'Anseo';
if (empty($on)) {
	// No competition open: only the list of competitions, to open one or create one.
	$ret['RESULTANSEO'][] = 'Concours|' . $RaView('concours');
} else {
	$ret['RESULTANSEO'][] = 'Accueil|' . $RaView('home');
	$ret['RESULTANSEO'][] = MENU_DIVIDER;

	$ret['RESULTANSEO']['PRE'][] = 'Pré-compétition';
	$ret['RESULTANSEO']['PRE'][] = 'Concours|' . $RaView('concours');
	$ret['RESULTANSEO']['PRE'][] = 'Jury – Arbitres – Entraîneurs|' . $RaView('jury');
	$ret['RESULTANSEO']['PRE'][] = 'Engagements|' . $RaView('entries');
	$ret['RESULTANSEO']['PRE'][] = 'Gén. cibles|' . $RaView('generate');
	$ret['RESULTANSEO']['PRE'][] = 'Affect. cibles|' . $RaView('place');
	if (is_file(dirname(__DIR__) . '/greffe/index.php')) {
		$ret['RESULTANSEO']['PRE'][] = 'Tarif (Greffe)|' . $CFG->ROOT_DIR . 'Modules/Custom/greffe/';
	}
	$ret['RESULTANSEO']['PRE'][] = 'Listes|' . $RaView('lists');
	$ret['RESULTANSEO']['PRE'][] = 'Fiches de marque ↗|' . $CFG->ROOT_DIR . 'Qualification/PrintScore.php';

	$ret['RESULTANSEO']['COMP'][] = 'Compétition';
	$ret['RESULTANSEO']['COMP'][] = 'Saisie résultat|' . $RaView('score');
	$ret['RESULTANSEO']['COMP'][] = 'Tireurs à égalité|' . $RaView('ties');
	$ret['RESULTANSEO']['COMP'][] = 'Édition classement|' . $RaView('ranking');
	$ret['RESULTANSEO']['COMP'][] = 'Phases finales ↗|' . $CFG->ROOT_DIR . 'Final/Individual/AbsIndividual.php';

	$ret['RESULTANSEO']['POST'][] = 'Post-compétition';
	$ret['RESULTANSEO']['POST'][] = 'Fichier FFTA ↗|' . $CFG->ROOT_DIR . 'Modules/Sets/FR/exports/index.php';
	$ret['RESULTANSEO']['POST'][] = 'Sauvegarde ↗|' . $CFG->ROOT_DIR . 'Tournament/TournamentExport.php';

	$ret['RESULTANSEO']['TOOLS'][] = 'Outils';
	$ret['RESULTANSEO']['TOOLS'][] = 'MAJ base licences ↗|' . $CFG->ROOT_DIR . 'Partecipants/LookupTableLoad.php';
	$ret['RESULTANSEO']['TOOLS'][] = 'Clubs ↗|' . $CFG->ROOT_DIR . 'Tournament/Countries.php';
	$ret['RESULTANSEO']['TOOLS'][] = 'Disciplines / catégories ↗|' . $CFG->ROOT_DIR . 'Tournament/ManDivClass.php';
	$ret['RESULTANSEO']['TOOLS'][] = 'Distances et blasons ↗|' . $CFG->ROOT_DIR . 'Tournament/ManDistances.php';
	$ret['RESULTANSEO']['TOOLS'][] = 'Restauration ↗|' . $CFG->ROOT_DIR . 'Tournament/TournamentImport.php';
	$ret['RESULTANSEO']['TOOLS'][] = 'Suppression compétition ↗|' . $CFG->ROOT_DIR . 'Tournament/TourDelete.php';
}
