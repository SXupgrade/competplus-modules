# Score finales (module Ianseo)

Saisir les phases finales **sur le terrain** : un créneau horaire à la fois, chaque match à ses
cibles, volée par volée. Même principe que **Planif finales** (qui place les phases sur les
cibles), mais pour le score.

Installation : depuis Compet+ Store, ou en déposant le dossier `score-finales/` dans
`Modules/Custom/`. Menus : **Modules ▸ Score finales** et, dans les menus **Phases finales
individuelles / par équipes**, **Score finales (module)**.

Droits, comme la saisie en tableau d'Ianseo : **Phases finales individuelles** (AclIndividuals) et
**Phases finales par équipes** (AclTeams), en lecture pour voir, en écriture pour saisir. Rien
n'est modifiable quand les finales individuelles ou par équipes sont verrouillées dans Ianseo.

## Avant

Les tableaux remplis dans Ianseo (classement des qualifications fait), et les heures et cibles
des matchs données (Planif finales ou pages de programmation d'Ianseo). Les matchs sans heure
sont rangés dans **Sans horaire**.

## Utilisation

- **Créneaux** (en haut) : `09h00 2/10` = matchs terminés / matchs du créneau, barre verte
  d'avancement. Le premier créneau non terminé s'ouvre.
- **Terrain** : les matchs dans l'ordre des cibles (`3A`/`3B` à deux par cible, `9`/`10` sur deux
  cibles), les cibles libres entre deux matchs signalées en pointillés. Le liseré de couleur est
  celui de l'épreuve dans Planif finales.
- **Saisie** : total de la volée, archer du haut puis du bas, volée après volée ; le curseur
  avance tout seul (Entrée / Tab aussi, retour arrière sur une case vide pour revenir).
  - Système de sets : volée gagnée en vert, égalité en jaune, points de set à droite.
  - Cumul : total à droite.
- **Résultat seul** : sans les volées, on tape le résultat final de chaque archer (points de set,
  ex. `6` et `2`, ou le total en cumul). En haut, *Volées* / *Résultat seul* choisit la saisie des
  matchs pas encore commencés (retenu par le navigateur) ; dans chaque match, « résultat seul » /
  « par volées » bascule ce match seul (ce qui était saisi dans l'autre mode est effacé, après
  confirmation). À l'égalité (5-5, ou totaux égaux), le barrage s'ouvre comme d'habitude.
- **Barrage** : apparaît à l'égalité après la dernière volée ; flèche(s) de barrage (`X`, `10`,
  `9`… `M`) et `◎` pour l'archer le plus près du centre.
- **abd.** : abandon (DNF), l'adversaire gagne.
- État du match : *à tirer*, *en cours*, *barrage*, *terminé* (vainqueur en vert, `✓`).

Chaque match s'enregistre seul, une seconde après la dernière saisie ou en quittant le match.
La page relit Ianseo toutes les 20 secondes quand personne n'y tape : plusieurs postes peuvent
saisir en même temps, chacun ses matchs.

## Ce qui est écrit dans Ianseo

Ce qu'écrit la saisie en tableau d'Ianseo (`Final/Individual/InsertPoint2.php`,
`Final/Team/InsertPoint2.php`), dans `Finals` (individuels) ou `TeamFinals` (équipes) :

| Donnée | Champ |
|---|---|
| Totaux des volées | `FinSetPoints` (`28\|27\|29`), somme dans `FinScore` |
| Points de set (système de sets) | `FinSetScore`, `FinSetPointsByEnd`, `FinWinnerSet` |
| Barrage | `FinTieBreak` (lettres des flèches), `FinTbDecoded`, `FinTbClosest` |
| Abandon | `FinIrmType` 5 (DNF), adversaire `FinTie` 2 |
| Résultat seul | `FinSetScore` (sets) ou `FinScore` (cumul), volées vides — comme la saisie en tableau d'Ianseo avec le seul score final |

Puis, une fois le match fini (ou s'il l'était avant une correction), le moteur d'Ianseo
(`move2NextPhase` / `move2NextPhaseTeam`) décide le vainqueur (`FinWinLose`, barrage, plus près
du centre) et le place au tour suivant ; les perdants des demi-finales vont en petite finale, ceux
des épreuves parentes dans leurs sous-épreuves. Un match en cours ne fait avancer personne.

Un match déjà saisi flèche par flèche (tablettes, saisie par flèches d'Ianseo) reste en lecture
seule : le corriger dans Ianseo. Le module ne garde rien à lui.
