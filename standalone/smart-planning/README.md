# Smart planning (module Ianseo)

Le **programme de la compétition** tel qu'il sera imprimé, modifiable directement sur la page :
un clic sur une ligne pour la changer, des boutons entre deux lignes pour en ajouter une. Il
remplace la saisie en tableau de **Compétition ▸ Programmation** (titre, sous-titre, texte, ordre,
durée et différé sur une seule ligne), sans la supprimer : les deux écrivent au même endroit.

Installation : depuis Compet+ Store, ou en déposant le dossier `smart-planning/` dans
`Modules/Custom/`. Menus : **Modules ▸ Smart planning** et **Compétition ▸ Smart planning
(module)**.

Droits, comme la page d'Ianseo : **Compétition ▸ Programmation** (cSchedule) en lecture pour voir,
en écriture pour modifier. Rien n'est modifiable quand la compétition est verrouillée.

## Utilisation

- **Un onglet par jour** (les jours de la compétition, plus tout jour qui a une ligne). **+ Jour**
  ouvre un autre jour (finales le lendemain…) : il est gardé dès qu'on y enregistre une ligne.
- **La feuille** montre le programme comme sur le papier. Chaque ligne a :
  - son heure de début, sa fin et sa durée ;
  - son **titre** (gras), son **sous-titre** (gras italique) et son **texte** ;
  - une couleur, à l'écran seulement : bleu pour un départ, bleu clair pour son échauffement, vert
    pour les finales, gris pour un moment ajouté, violet pour une phase placée sur le terrain ;
  - « ∥ en même temps » quand elle commence à la même heure que la précédente.
- **Cliquer une ligne** la modifie sur place. Titre, sous-titre et texte portent leur étiquette.
  En dessous se règlent le jour, le début, la durée et le **retard** :
  - **Départ** : l'horaire et le texte (les notes du départ) ; le titre et le nom du départ
    viennent des sessions d'Ianseo ;
  - **Échauffement d'un départ** : son heure et sa durée (son jour est celui du départ) ;
  - **Finales** : elles se placent dans **Planif finales** (le clic l'ouvre) ou dans Ianseo.
- **Entre deux lignes** : **+ Moment**, **Pause**, **Repas**, **Greffe**, **Remise des prix**,
  **Texte** ajoutent une ligne qui commence à la fin de la précédente.
- **Retard** (« différé » dans Ianseo) : +5, +10, +15 ou +30 minutes. Comme dans Ianseo, il vaut
  pour cette ligne **et toutes les suivantes de la journée**, jusqu'à une ligne marquée **fin du
  retard**. Il est imprimé dans la marge (« retard +15 min »).
- **Départs sans horaire** (à droite) : une distance d'un départ sans jour ni heure n'est pas
  imprimée ; **Programmer** lui en donne.
- **PDF du jour** / **PDF du programme** : la version imprimée, en A4, au même dessin que l'écran
  (logos de la compétition, une bande par jour, une ligne par moment).

## Ce qui est lu et écrit dans Ianseo

- Lecture : exactement les données du PDF « Programme » d'Ianseo (`Scheduler::GetSchedule()`),
  retard déjà reporté sur les lignes suivantes.
- Une ligne ajoutée ici : table `Scheduler` (`SchDay`, `SchStart`, `SchDuration`, `SchTitle`,
  `SchSubTitle`, `SchText`, `SchShift`), comme la page d'Ianseo. L'ordre de deux lignes à la même
  heure suit leur création.
- Un départ : `DistanceInformation` de cette distance (`DiDay`, `DiStart`, `DiDuration`, `DiShift`,
  `DiOptions` ; `DiWarmStart` et `DiWarmDuration` pour l'échauffement).
- Les finales ne sont pas modifiées ici.
- Le module ne garde rien à lui : rien à convertir d'une version à l'autre.

## Développement

- `tests/check.sh` : syntaxe et règles sans base de données (heures, retards, durées, lignes du
  programme construites depuis les données d'Ianseo).
- `tools/package.sh [dossier]` : construit `smart-planning-<version>.zip` (un seul dossier racine,
  sans `tools/` ni `tests/`, avec `LICENSE` et `NOTICE`).
