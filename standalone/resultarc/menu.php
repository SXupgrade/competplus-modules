<?php
/*
 * Result'Arc — its own entry in Ianseo's menu bar, with the module's screens as sub-menus, grouped
 * like the module's left menu. Ianseo includes every Modules/Custom/<id>/menu.php from inside
 * get_which_menu($on); $on is true when a competition is open. Each screen opens with ?v=<screen>.
 * Entries marked ↗ open Ianseo's own screen.
 */
$RaUrl = $CFG->ROOT_DIR . 'Modules/Custom/resultarc/';
$RaView = function ($view) use ($RaUrl) {
	return $RaUrl . 'index.php?v=' . $view;
};
$ret['RESULTARC'][] = 'Result\'Arc';
if (empty($on)) {
	// No competition open: only the list of competitions, to open one or create one.
	$ret['RESULTARC'][] = 'Concours|' . $RaView('concours');
} else {
	$ret['RESULTARC'][] = 'Accueil|' . $RaView('home');
	$ret['RESULTARC'][] = MENU_DIVIDER;

	$ret['RESULTARC']['PRE'][] = 'Pré-compétition';
	$ret['RESULTARC']['PRE'][] = 'Concours|' . $RaView('concours');
	$ret['RESULTARC']['PRE'][] = 'Jury – Arbitres – Entraîneurs|' . $RaView('jury');
	$ret['RESULTARC']['PRE'][] = 'Engagements|' . $RaView('entries');
	$ret['RESULTARC']['PRE'][] = 'Gén. cibles|' . $RaView('generate');
	$ret['RESULTARC']['PRE'][] = 'Affect. cibles|' . $RaView('place');
	if (is_file(dirname(__DIR__) . '/greffe/index.php')) {
		$ret['RESULTARC']['PRE'][] = 'Tarif (Greffe)|' . $CFG->ROOT_DIR . 'Modules/Custom/greffe/';
	}
	$ret['RESULTARC']['PRE'][] = 'Listes|' . $RaView('lists');
	$ret['RESULTARC']['PRE'][] = 'Fiches de marque ↗|' . $CFG->ROOT_DIR . 'Qualification/PrintScore.php';

	$ret['RESULTARC']['COMP'][] = 'Compétition';
	$ret['RESULTARC']['COMP'][] = 'Saisie résultat|' . $RaView('score');
	$ret['RESULTARC']['COMP'][] = 'Tireurs à égalité|' . $RaView('ties');
	$ret['RESULTARC']['COMP'][] = 'Édition classement|' . $RaView('ranking');
	$ret['RESULTARC']['COMP'][] = 'Phases finales ↗|' . $CFG->ROOT_DIR . 'Final/Individual/AbsIndividual.php';

	$ret['RESULTARC']['POST'][] = 'Post-compétition';
	$ret['RESULTARC']['POST'][] = 'Fichier FFTA ↗|' . $CFG->ROOT_DIR . 'Modules/Sets/FR/exports/index.php';
	$ret['RESULTARC']['POST'][] = 'Sauvegarde ↗|' . $CFG->ROOT_DIR . 'Tournament/TournamentExport.php';

	$ret['RESULTARC']['TOOLS'][] = 'Outils';
	$ret['RESULTARC']['TOOLS'][] = 'MAJ base licences ↗|' . $CFG->ROOT_DIR . 'Partecipants/LookupTableLoad.php';
	$ret['RESULTARC']['TOOLS'][] = 'Clubs ↗|' . $CFG->ROOT_DIR . 'Tournament/Countries.php';
	$ret['RESULTARC']['TOOLS'][] = 'Disciplines / catégories ↗|' . $CFG->ROOT_DIR . 'Tournament/ManDivClass.php';
	$ret['RESULTARC']['TOOLS'][] = 'Distances et blasons ↗|' . $CFG->ROOT_DIR . 'Tournament/ManDistances.php';
	$ret['RESULTARC']['TOOLS'][] = 'Restauration ↗|' . $CFG->ROOT_DIR . 'Tournament/TournamentImport.php';
	$ret['RESULTARC']['TOOLS'][] = 'Suppression compétition ↗|' . $CFG->ROOT_DIR . 'Tournament/TourDelete.php';
}
