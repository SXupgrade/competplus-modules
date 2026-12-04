# Smart FOP (module Ianseo)

**L'aménagement du terrain** tel qu'il sera imprimé, modifiable directement sur le plan. Il
remplace la colonne « Cibles » de **Compétition ▸ Programmation** et son format
`#1-#N@Distance@Catégorie@Blason`, sans la supprimer : les deux écrivent au même endroit.

Installation : depuis Compet+ Store, ou en déposant le dossier `smart-fop/` dans
`Modules/Custom/`. Menus : **Modules ▸ Smart FOP** et **Compétition ▸ Smart FOP (module)**.

Droits, comme la page d'Ianseo : **Compétition ▸ Programmation** (cSchedule) en lecture pour voir,
en écriture pour modifier. Rien n'est modifiable quand la compétition est verrouillée.

## Utilisation

- **Un onglet par jour.** Chaque créneau est un bloc :
  - à gauche, l'heure, le titre et ses lignes, et d'où il vient (Départ, Échauffement, Phase
    ajoutée, Finales) ;
  - à droite, les cibles en colonnes et quatre rangées : distance, **zones** colorées (pour qui),
    places **A-B-C-D** (grisées quand un archer y est placé, pour un départ), **blason**.
- **Cliquer une zone** (ou **Modifier**) ouvre le bloc :
  - **glisser les poignées** d'une zone change sa première ou sa dernière cible ;
  - chaque zone se règle aussi avec **− / +** (cibles), et ses champs distance, « pour qui »
    (catégories, arme…) et blason, avec des suggestions tirées de la compétition ;
  - **+ Zone** ajoute une zone sur les premières cibles libres ; **✕** la retire ;
  - l'aperçu du bloc suit la saisie ; rien n'est écrit avant **Enregistrer**.
- **Départ** : tant que rien n'est saisi, ses zones sont **calculées par Ianseo** à partir des
  archers placés (« auto ») : cibles qui se suivent avec le même blason et la même distance. Les
  modifier les fige ; **Revenir au calcul automatique** efface la saisie.
- **Entre deux blocs** : **+ Entraînement**, **+ Échauffement**, **+ Autre phase** placent une
  nouvelle phase sur le terrain (titre, précision, jour, heure, durée, zones). Elle s'ajoute aussi
  au programme (Smart planning, Programmation d'Ianseo).
- **Finales** et **échauffements des finales** : affichés ; ils se placent dans **Planif finales**
  ou dans Ianseo. L'échauffement d'un départ suit le terrain de son départ.
- **PDF du jour** / **PDF du terrain** : la version imprimée, une page par jour (paysage au-delà
  de 24 cibles), au même dessin que l'écran.

## Ce qui est lu et écrit dans Ianseo

- Lecture : les mêmes sources que le PDF « Aménagement du terrain » d'Ianseo — départs
  (`DistanceInformation.DiTargets`, sinon les archers placés), lignes du programme avec des cibles
  (`Scheduler.SchTargets`), matchs des finales (`FinSchedule`), échauffements des finales
  (`FinWarmup`). Chaque source fait son propre bloc : un départ et des finales à la même heure ne
  se mélangent plus.
- Écriture, au format d'Ianseo (`1-12@18@Classique@Trispot 40,13-20@18@Poulies`) :
  `DiTargets` d'un départ, ou une ligne `Scheduler` (avec `SchTargets`) pour une phase ajoutée.
  Virgules et « @ » sont retirés des libellés ; deux zones d'un même bloc ne peuvent pas se
  chevaucher.
- Le module ne garde rien à lui : rien à convertir d'une version à l'autre.

## Développement

- `tests/check.sh` : syntaxe et règles sans base de données (lecture et écriture du format
  d'Ianseo, chevauchements, regroupement des cibles, zones calculées depuis les archers).
- `tools/package.sh [dossier]` : construit `smart-fop-<version>.zip` (un seul dossier racine, sans
  `tools/` ni `tests/`, avec `LICENSE` et `NOTICE`).
