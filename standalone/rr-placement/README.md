# Placement des poules (module Ianseo)

Place les équipes (ou les archers) dans le **premier niveau d'un round robin** selon un ordre choisi
par l'organisateur, par exemple le classement national de l'an dernier, au lieu du classement des
qualifications. Le dessin des poules reste celui d'Ianseo : mêmes poules, mêmes places, même ordre
des rencontres, mêmes cibles.

Installation : depuis Compet+ Store, ou en déposant le dossier `rr-placement/` dans
`Modules/Custom/`. Menu **Modules ▸ Placement des poules** (et dans le menu « Matchs de Poules »
d'Ianseo quand il est affiché). Droit : Round robin d'Ianseo, en lecture pour voir, en écriture pour
placer.

## Le principe

Dans Ianseo, chaque place du niveau 1 attend « le n-ième des qualifications »
(`RoundRobinParticipants.RrPartSourceRank`), selon le serpentin réglé dans Affectation de groupe.
- Votre tête de série n° n prend la place prévue pour le n-ième des qualifications.
- Un même ordre donne donc toujours les mêmes poules, comme le ferait Ianseo avec ce classement.
- Dans les poules, cliquer deux places échange leurs occupants (cela échange les deux têtes de série).
- Une place peut rester vide (exempt) : l'équipe présente gagne la rencontre, comme dans Ianseo.

## L'ordre

- La liste part du placement actuel, sinon de l'ordre des qualifications (rang Ianseo, puis les
  équipes sans rang par nom).
- On la range en glissant les lignes ou avec les flèches.
- **Coller une liste** depuis un tableur : une ligne par équipe, le rang puis le code club ou le nom
  (pour une épreuve individuelle : la licence ou le nom). Séparateurs acceptés : tabulation,
  point-virgule, virgule, espaces. Les lignes reconnues prennent leur rang, les autres équipes restent
  à la suite dans leur ordre ; les lignes non reconnues sont affichées.
- L'ordre est enregistré par épreuve dans la compétition, appliqué ou non.

## Appliquer

« Appliquer ce placement » écrit comme Ianseo le fait pour la D1 2026
(`Modules/RoundRobin/AbsRobin-action.php`) :
- `RrPartParticipant` / `RrPartSubTeam` de chaque place du niveau 1 ;
- `RrMatchAthlete` / `RrMatchSubTeam` de chaque rencontre de cette place, par `RoundRobinGrids` ;
- les exempts du niveau 1 (`RrMatchTie=2`, `RrMatchWinLose=1` pour l'équipe présente) ;
- l'épreuve est marquée « niveau 1 affecté » (`EvE1ShootOff=1`), ce qui ouvre la saisie des scores
  des poules dans Ianseo.

Rien d'autre n'est touché : ni les niveaux suivants, que Ianseo remplit d'après les classements des
poules, ni les cibles, ni les horaires.

« Revenir au placement d'Ianseo » réapplique l'ordre des qualifications.

## Garde-fous

- **Rencontres commencées** : dès qu'une rencontre du niveau 1 a un score, des flèches, une
  signature ou un IRM, le placement est figé. Le message indique les poules et tours concernés et
  quoi effacer dans Ianseo pour pouvoir changer.
- **Ianseo réaffecte** : si les poules ne correspondent plus à ce que le module a écrit (par exemple
  après « Affecter » dans la gestion des round robin d'Ianseo), l'écran le signale et propose de
  réappliquer l'ordre enregistré.
- **Équipes non formées** : seules les équipes qu'Ianseo a formées pour l'épreuve (`Teams`,
  `TeFinEvent=1`) peuvent être placées. S'il en manque, l'écran le dit et rappelle la marche à suivre
  (inscrire les archers avec la participation « équipes », puis Qualifications ›
  « Création des Équipes »).
- **Verrouillage** : rien n'est écrit tant que les qualifications sont verrouillées dans Ianseo.

## Portée

Niveau 1 de tout round robin dont les places attendent le classement des qualifications, en équipes
comme en individuel. Testé sur une compétition FFTA « Division 1 — format 2026 ».

## Données

| Où | Quoi |
|---|---|
| `ModulesParameters` `RrPlacement` / `order.<équipes 0/1>.<épreuve>`, par compétition | ordre enregistré, ce qui a été appliqué et quand |
| `RoundRobinParticipants`, `RoundRobinMatches`, `Events.EvE1ShootOff` | écriture du placement, comme Ianseo |

## Fichiers

| Fichier | Rôle |
|---|---|
| `lib/placement.php` | Lecture des poules, ordre enregistré, liste collée, écriture. |
| `api.php`, `index.php`, `assets/` | Écran. |
| `tests/check.sh` | Syntaxe et règles sans base (liste collée, places, exempts). |
| `tools/package.sh` | Construit `rr-placement-<version>.zip` pour le store. |
