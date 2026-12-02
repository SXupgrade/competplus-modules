<?php
/**
 * The FFTA referee report ("Rapport d'arbitre", Règlements sportifs et arbitrage, annexe 2), as
 * questions of Ianseo's final report (table FinalReportQ). Answers go to FinalReportA, one row per
 * question and competition, like Ianseo's own final report.
 *
 * Ids: "F" + section letter (+ 2 digits for a question). Ianseo's own questions (Italian federation)
 * use A–Z sections and a01…z01: no id starts with F, so both sets live side by side. Ianseo sorts by
 * id, so a section header ("FG") comes right before its questions ("FG01"…).
 *
 * FrqStatus is Ianseo's mask on Tournament.ToCategory (1 outdoor, 2 indoor, 4 field, 8 3D,
 * 16 beursault), plus 32 = Run Archery (ToType 48), a bit Ianseo does not use.
 * FrqType: -1 section, 0 text (FrqOptions = max length), 1 text area (cols|rows), 2 yes/no,
 * 3 one choice (FrqOptions = a|b|c), 4 several choices.
 *
 * Extra keys, used by this module only (not stored): 'ui' (date, number, check, hours), 'prefill'
 * (value read from Ianseo when the answer is empty), 'day' (départ number of a schedule cell),
 * 'row' (schedule row label), 'short' (label in the PDF).
 */

const RAR_TARGET = 1 | 2 | 16; // outdoor, indoor 18 m, beursault: form "Tir à l'arc Extérieur et Tir à 18m"
const RAR_FIELD = 4 | 8;        // field, nature, 3D: form "Tir en campagne, Parcours Nature et Tir sur Cibles 3D"
const RAR_RUN = 32;             // Run Archery (ToType 48)
const RAR_ALL = RAR_TARGET | RAR_FIELD | RAR_RUN;
const RAR_CHECK_OPTIONS = 'Conforme|Non conforme|N/A';
const RAR_SCHEMA_VERSION = 1;

function rar_schema(): array
{
    static $schema = null;
    if ($schema !== null) {
        return $schema;
    }
    $q = [];
    $sec = function (string $id, string $title, int $status) use (&$q) {
        $q[] = ['id' => $id, 'status' => $status, 'type' => -1, 'question' => $title, 'options' => ''];
    };
    $add = function (string $id, int $status, int $type, string $question, string $options = '', array $extra = []) use (&$q) {
        $q[] = ['id' => $id, 'status' => $status, 'type' => $type, 'question' => $question, 'options' => $options] + $extra;
    };
    $checks = function (string $letter, string $title, int $status, array $items) use ($sec, $add) {
        $sec('F' . $letter, $title, $status);
        foreach ($items as $i => $label) {
            $add(sprintf('F%s%02d', $letter, $i + 1), $status, 3, $label, RAR_CHECK_OPTIONS, ['ui' => 'check']);
        }
    };

    // ── Competition ─────────────────────────────────────────────────────────
    $sec('FA', 'Concours', RAR_ALL);
    $add('FA01', RAR_TARGET | RAR_FIELD, 3, 'Niveau du concours', 'France|Régional|Département|Sélectif simple');
    $add('FA02', RAR_RUN, 3, 'Niveau du concours', 'Run Archery Tour|Autre compétition officielle');
    $add('FA03', RAR_ALL, 0, 'Concours du', '10', ['ui' => 'date', 'prefill' => 'from']);
    $add('FA04', RAR_ALL, 0, 'au', '10', ['ui' => 'date', 'prefill' => 'to']);
    $add('FA05', RAR_ALL, 0, 'Département', '3', ['prefill' => 'department']);
    $add('FA06', RAR_ALL, 0, 'Comité régional', '60', ['prefill' => 'region']);
    $add('FA07', RAR_ALL, 0, 'Club organisateur', '100', ['prefill' => 'club']);
    $add('FA08', RAR_ALL, 0, 'N° d’agrément', '20', ['prefill' => 'clubCode']);
    $add('FA09', RAR_ALL, 0, 'Arbitre responsable', '100', ['prefill' => 'chairJudge']);
    $add('FA10', RAR_ALL, 1, 'Adjoints', '70|2', ['prefill' => 'judges']);
    $add('FA11', RAR_ALL, 1, 'Stagiaires', '70|2', ['prefill' => 'trainees']);
    $add('FA12', RAR_TARGET, 0, 'Type de concours (2x70m, Fédéral, Salle…)', '100', ['prefill' => 'type']);
    $add('FA13', RAR_FIELD, 0, 'Inspection du parcours le', '10', ['ui' => 'date']);
    $add('FA14', RAR_FIELD, 0, 'Inspection du parcours par', '100');
    $add('FA15', RAR_ALL, 0, 'Conditions atmosphériques', '150');
    $add('FA16', RAR_TARGET, 0, 'Hauteur des centres des blasons (cm)', '5', ['ui' => 'number']);
    $add('FA17', RAR_TARGET | RAR_RUN, 0, 'Nombre de cibles', '5', ['ui' => 'number', 'prefill' => 'targets']);
    $add('FA18', RAR_TARGET, 0, 'Nombre de départs', '3', ['ui' => 'number', 'prefill' => 'sessions']);
    $add('FA19', RAR_ALL, 0, 'Nombre de participants', '5', ['ui' => 'number', 'prefill' => 'participants']);
    $add('FA20', RAR_TARGET, 0, 'Blasons utilisés', '150', ['prefill' => 'faces']);

    // ── Appeal jury ─────────────────────────────────────────────────────────
    $sec('FB', 'Jury d’appel', RAR_ALL);
    $add('FB01', RAR_ALL, 0, 'Président', '100', ['prefill' => 'juryChair']);
    $add('FB02', RAR_ALL, 1, 'Membres', '70|2', ['prefill' => 'jury']);
    $add('FB03', RAR_ALL, 1, 'Suppléants', '70|2', ['prefill' => 'juryAlt']);
    $add('FB04', RAR_TARGET | RAR_FIELD, 2, 'Distinctions internationales (envoyer la demande dans les 48 h)');

    // ── Field of play, target archery ────────────────────────────────────────
    $sec('FC', 'Terrain : mesures', RAR_TARGET);
    foreach (['90 m', '70 m', '60 m', '50 m', '30 m', '25 m', '20 m', '18 m'] as $i => $d) {
        $add(sprintf('FC%02d', $i + 1), RAR_TARGET, 0, 'Distance ' . $d . ' : mesure', '20', ['short' => $d]);
    }
    foreach (['Couloirs H/F', 'Couloirs cibles', 'Lignes 3 m/tir', 'Lignes 1 m/tir', 'Ligne média', 'Ligne d’attente', 'Ligne des arcs'] as $i => $d) {
        $add(sprintf('FC%02d', $i + 11), RAR_TARGET, 0, $d, '20', ['short' => $d]);
    }

    // ── Formats, field / 3D / nature ─────────────────────────────────────────
    $sec('FD', 'Format de l’épreuve', RAR_FIELD);
    $add('FD01', RAR_FIELD, 3, 'Campagne', '12 inconnues + 12 connues|12 inconnues puis 12 connues|ARROW-HEAD');
    $add('FD02', RAR_FIELD, 0, '3D : 24 cibles – nombre de départs', '3', ['ui' => 'number']);
    $add('FD03', RAR_FIELD, 2, '3D : finales');
    $add('FD04', RAR_FIELD, 3, 'Nature', '1x21 cibles|2x21 cibles|1x42 cibles');
    $add('FD05', RAR_FIELD, 0, 'Nature (2x le même parcours) : changement blasons/distances pour le 2e tir', '150');

    // ── Formats, run archery ─────────────────────────────────────────────────
    $sec('FE', 'Run Archery', RAR_RUN);
    $add('FE01', RAR_RUN, 4, 'Épreuves', 'Run Archery Long|Run Archery Court|Run Archery Combiné|Run Archery Relais|Run Archery Relais Mixte');
    $add('FE02', RAR_RUN, 0, 'Nombre de départs', '3', ['ui' => 'number', 'prefill' => 'sessions']);
    $add('FE03', RAR_RUN, 0, 'Officiels : nombre de spotters', '3', ['ui' => 'number']);
    $add('FE04', RAR_RUN, 0, 'Officiels : nombre de commissaires de course', '3', ['ui' => 'number']);
    $add('FE05', RAR_RUN, 0, 'Officiels : nombre de chronométreurs', '3', ['ui' => 'number']);

    // ── Points to check, target archery ──────────────────────────────────────
    $checks('F', 'Sécurité et signalisation', RAR_TARGET, ['Sécurité', 'Signalisation', 'Feux', 'Horloges', 'Panneaux bicolores', 'Son', 'Électronique', 'Rythme de tir']);
    $checks('G', 'Cibles', RAR_TARGET, ['Chevalets', 'Stramit/paille/mousse', 'Blasons et fixation', 'Drapeaux pour le vent', 'N° de cibles et pas de tir', 'Position des archers', 'Inclinaison des cibles', 'Fixations des cibles', 'Échauffement']);
    $checks('H', 'Rechange', RAR_TARGET, ['Lampes', 'Blasons', 'Agrafeuses/agrafes/clous', 'Stramit/paille/mousse', 'Renforts de stramit/centres']);
    $checks('I', 'Divers', RAR_TARGET, ['Sonorisation', 'Tableau d’affichage', 'Plaquettes de marque', 'Toilettes', 'Poubelles', 'Chaises', 'Tables', 'Abri pour les archers', 'Publicité', 'Accès handicapés', 'Toilettes handicapés']);

    // ── Points to check, field / 3D / nature ─────────────────────────────────
    $checks('J', 'Sécurité', RAR_FIELD, ['Plan du parcours', 'Fléchage du parcours', 'Arrêtés municipaux', 'Aménagement pas de tir', 'Fixation des cibles']);
    $checks('K', 'Parcours', RAR_FIELD, ['Conformité au règlement', 'Distance', 'Nature des buttes', 'N° de cibles au pas d’attente', 'Distance au pas de tir', 'Piquets distances connues', 'Piquets distances inconnues', 'Piquets pour les jeunes', 'Disposition du pas de tir', 'Angle des cibles/pas de tir', 'Conformité des blasons', 'Zonage (ex : zone 11…)', 'Fixation des blasons', 'Photos des cibles (3D)']);
    $checks('L', 'Contrôle du temps', RAR_FIELD, ['Arbitres', 'Chronométreurs', '1 chrono/peloton']);
    $checks('M', 'Matériel de rechange', RAR_FIELD, ['Buttes', 'Cibles 3D/blasons', 'Agrafeuse/clous']);
    $checks('N', 'Divers', RAR_FIELD, ['Buttes d’entraînement', 'Dossards', 'Feuilles de marques', 'Tableau d’affichage', 'Abris pour archers', 'Publicités', 'Toilettes', 'Poubelles', 'Talkies-walkies']);

    // ── Points to check, run archery ─────────────────────────────────────────
    $checks('O', 'Sécurité', RAR_RUN, ['Plan du parcours', 'Fléchage des parcours', 'Contrôle des accès', 'Aménagement du pas de tir', 'Fixation des cibles']);
    $checks('P', 'Parcours de course', RAR_RUN, ['Conformité au règlement', 'Boucles de course', 'Boucles de pénalité', 'Aire de départ', 'Aire de relais', 'Aire d’arrivée']);
    $checks('Q', 'Stand de tir', RAR_RUN, ['Sécurité derrière les cibles', 'Distance et hauteur de tir', 'Numéro des cibles et des pas', 'Espaces de tir (1,2 m à 1,5 m)', 'Mécanisme cibles à bascule', 'Fixation des blasons', 'Tapis de tir', 'Indicateurs de vent', 'Plots de flèches', 'Racks arcs de rechange']);
    $checks('R', 'Contrôle du temps', RAR_RUN, ['Chronomètres manuels', 'Système électronique']);
    $checks('S', 'Matériel de rechange', RAR_RUN, ['Buttes', 'Cibles/blasons', 'Agrafeuse/clous']);
    $checks('T', 'Divers', RAR_RUN, ['Buttes d’entraînement', 'Dossards', 'Zone de ravitaillement', 'Tableau d’affichage', 'Abris pour archers', 'Publicités', 'Toilettes', 'Poubelles']);

    // ── Records and schedule ─────────────────────────────────────────────────
    $sec('FU', 'Records et horaires des tirs', RAR_ALL);
    $add('FU01', RAR_TARGET | RAR_FIELD, 2, 'Records / meilleures performances (envoyer le formulaire à la FFTA)');
    $add('FU02', RAR_ALL, 0, 'Entraînement (minutes)', '4', ['ui' => 'number']);
    $add('FU03', RAR_TARGET, 2, 'Volées d’essai');
    $n = 10;
    foreach (['Début des tirs', 'Fin des tirs', 'Finales', 'Fin', 'Podiums'] as $row) {
        for ($d = 1; $d <= 4; $d++) {
            $add(sprintf('FU%02d', $n++), RAR_TARGET, 0, $row . ' – départ ' . $d, '5', ['ui' => 'time', 'row' => $row, 'day' => $d]);
        }
    }
    $add('FU40', RAR_FIELD | RAR_RUN, 0, 'Début des tirs', '5', ['ui' => 'time']);
    $add('FU41', RAR_FIELD | RAR_RUN, 0, 'Pause repas', '11');
    $add('FU42', RAR_FIELD | RAR_RUN, 0, 'Fin des tirs', '5', ['ui' => 'time']);
    $add('FU43', RAR_FIELD | RAR_RUN, 0, 'Finales', '11');
    $add('FU44', RAR_FIELD | RAR_RUN, 0, 'Fin', '5', ['ui' => 'time']);
    $add('FU45', RAR_FIELD | RAR_RUN, 0, 'Podium', '5', ['ui' => 'time']);

    // ── Venue ────────────────────────────────────────────────────────────────
    $sec('FV', 'Accueil', RAR_ALL);
    $add('FV01', RAR_ALL, 2, 'Antenne médicale');
    $add('FV02', RAR_TARGET, 3, 'Éclairage', 'Naturel|Artificiel : bon|Artificiel : moyen|Artificiel : mauvais');

    // ── Observations ─────────────────────────────────────────────────────────
    $sec('FW', 'Observations', RAR_ALL);
    $add('FW01', RAR_ALL, 1, 'Détail des problèmes rencontrés (points à contrôler)', '70|4');
    $add('FW02', RAR_ALL, 1, 'Problèmes ayant perturbé le concours', '70|5');
    $add('FW03', RAR_ALL, 1, 'Problèmes rencontrés avec les arbitres', '70|5');
    $add('FW04', RAR_ALL, 1, 'Points positifs pour le club', '70|5');
    $add('FW05', RAR_ALL, 1, 'Points à améliorer pour le club', '70|4');

    // ── Closing ──────────────────────────────────────────────────────────────
    $sec('FX', 'Résultats et signature', RAR_ALL);
    $add('FX01', RAR_ALL, 2, 'Résultats transmis à la FFTA par voie dématérialisée, avec tous les arbitres saisis dans le logiciel');
    $add('FX02', RAR_ALL, 0, 'Fait à', '60', ['prefill' => 'where']);
    $add('FX03', RAR_ALL, 0, 'Le', '10', ['ui' => 'date', 'prefill' => 'today']);

    return $schema = $q;
}

/** Which form a competition uses: 'run' (ToType 48), 'field' (field / 3D / nature) or 'target'. */
function rar_form_of(array $tour): string
{
    if ((int)$tour['ToType'] === 48) {
        return 'run';
    }
    return ((int)$tour['ToCategory'] & RAR_FIELD) ? 'field' : 'target';
}

function rar_form_bit(string $form): int
{
    return ['target' => RAR_TARGET, 'field' => RAR_FIELD, 'run' => RAR_RUN][$form] ?? RAR_TARGET;
}

function rar_form_title(string $form): string
{
    return [
        'target' => 'Rapport d’arbitre : Tir à l’arc Extérieur et Tir à 18m',
        'field' => 'Rapport d’arbitre : Tir en campagne, Parcours Nature et Tir sur Cibles 3D',
        'run' => 'Rapport d’arbitre : Run-Archery',
    ][$form] ?? 'Rapport d’arbitre';
}

/** Questions (sections included) of one form. */
function rar_questions(string $form): array
{
    $bit = rar_form_bit($form);
    return array_values(array_filter(rar_schema(), fn($q) => ($q['status'] & $bit) !== 0));
}
