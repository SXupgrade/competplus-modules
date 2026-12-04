# Planif finales (module Ianseo)

Planifier les phases finales **sur le terrain** plutôt qu'épreuve par épreuve : des créneaux
horaires en lignes, les cibles du terrain en colonnes, et les phases des épreuves posées dessus
en blocs par glisser-déposer. Chaque bloc écrit dans Ianseo l'heure et les cibles de ses duels.

Installation : depuis Compet+ Store, ou en déposant le dossier `planif-finales/` dans
`Modules/Custom/`. Menus : **Modules ▸ Planif finales** et, dans les menus **Phases finales
individuelles / par équipes**, **Planif finales (module)**.

Droits, comme les pages de programmation d'Ianseo : **Compétition ▸ Programmation** (cSchedule) en
lecture pour voir, en écriture pour modifier. Rien n'est modifiable quand la compétition est
verrouillée dans Ianseo.

## Avant

Dans Ianseo, créer les épreuves et leur première phase (et, si besoin, les sous-épreuves qui
prennent les perdants d'une épreuve parente). Le module ne crée ni ne modifie d'épreuve.

## Utilisation

- **Cibles** (en haut) : première et dernière cible du terrain.
- **Journées** : les créneaux sont rangés par jour, sous un en-tête (`Sam. 28/11`).
  - **+ Jour** (en bas) : une nouvelle journée après la dernière, avec un premier créneau.
  - Date de l'en-tête : déplace tous les créneaux de ce jour.
  - Liste du jour d'un créneau : change ce créneau seul de jour (dès qu'il y a deux jours).
  - Un jour en dehors des dates de la compétition est accepté et signalé en orange.
- **Décaler les horaires** : après un changement d'heure ou de durée d'un créneau, le bouton
  **↓ Décaler la suite (n)** recale les créneaux qui le suivaient ce jour-là : chacun commence à
  la fin du précédent, selon sa durée. **↓ Enchaîner le jour** (en-tête du jour) recale toute la
  journée depuis son premier créneau. Sans clic, rien ne bouge.
- **+ Créneau** : ajoute une ligne (heure, durée en minutes) au dernier jour, ou au jour choisi
  avec le **+ Créneau** de son en-tête. On peut aussi déposer un bloc directement sur la zone en
  pointillés : le créneau est créé.
- **Palette** (à gauche) : chaque épreuve et ses phases (1/8, 1/4, 1/2, Bronze, Finale), avec le
  nombre de duels réellement tirés (sans les byes). Les sous-épreuves sont rangées sous leur
  parente, à tous les niveaux (« ↳ pl. 9–16 », puis « ↳ pl. 13–16 » en dessous).
- **Glisser** une phase sur un créneau, à la cible voulue. **Cliquer** une phase la place sur les
  premières cibles libres du créneau du bloc sélectionné (ou du dernier créneau).
- **Cliquer un bloc** : 
  - `●│●` un archer par cible (2 cibles par duel) / `●●` les deux archers sur la même cible ;
  - `␣ vide` : une cible vide entre deux duels ;
  - `×` : retirer du terrain (ou glisser le bloc vers la palette).
- Clavier sur un bloc sélectionné : ← → une cible, ↑ ↓ créneau précédent / suivant, Suppr.

Repères visuels : bloc **rayé rouge** = cible prise deux fois au même moment, ou bloc qui
dépasse le terrain ; **!** orange = phase placée avant la phase qui la précède ; contour orange =
bloc modifié depuis dans Ianseo (bouton **↻ à réécrire**).

## Ce qui est écrit dans Ianseo

Exactement ce qu'écrivent ses pages « Numéro de cible » et « Programmation »
(`Final/Individual/WriteTarget.php`, `WriteDateTime.php`, et leurs équivalents équipes) :

| Donnée | Où |
|---|---|
| Jour, heure, durée de chaque duel de la phase | `FinSchedule.FSScheduledDate / Time / Len` |
| Cible de chaque archer (ou équipe) | `FinSchedule.FSTarget` (`0007`), `FSLetter` (`0007`, ou `0007A` / `0007B` à deux par cible) |
| Un ou deux archers par cible pour la phase | bit de la phase dans `Events.EvFinalAthTarget` |

Les duels avec un bye au premier tour (tête de série sans adversaire) n'ont pas de cible, comme
avec l'option « - » d'Ianseo. Retirer un bloc efface l'heure et les cibles de cette phase.

Au premier affichage, le plan est repris de ce qu'Ianseo a déjà (phases avec une heure). Le plan
lui-même (créneaux, blocs) est gardé dans `ModulesParameters` « PlanifFinales » / « plan » de la
compétition.

Changer la première phase d'une épreuve dans Ianseo efface sa programmation : le bloc passe en
contour orange, **↻ à réécrire** la remet.

## Fichiers

- `index.php`, `assets/` : la page (glisser-déposer au pointeur : souris, stylet, tactile).
- `api.php` : `state` (épreuves, phases, plan), `save` (plan complet, jeton de session).
- `lib/planif.php` : phases, byes, placement des duels, écriture dans Ianseo, reprise.
- `tests/check.sh` : contrôles sans base. `tools/package.sh` : zip pour store.competplus.fr.
