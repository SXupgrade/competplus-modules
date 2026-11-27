# eArchery (`earchery`) — module Ianseo autonome

Petit jeu de tir à l'arc pour patienter entre deux volées. C'est un jeu original, dessiné en
canvas, sans image ni dépendance externe. Module du Compet+ Store, installé dans
`Modules/Custom/earchery/`. Il remplace le prototype `modules/earchery` de `competplus-modules`.

## Le jeu

- Choix du nom et du niveau :
  - **Débutant** : 18 m, grande cible, pas de vent ;
  - **Confirmé** : 30 m, vent à compenser ;
  - **Expert** : 50 m, petite cible, vent qui change pendant la volée.
- **Appuyer** pour bander l'arc : un cercle se remplit autour du viseur.
- **Viser** : le viseur bouge avec la respiration, et tremble davantage si l'on tient trop
  longtemps.
- **Relâcher** quand le cercle est vert. Relâcher trop tôt fait tomber la flèche, et le vent la
  pousse.
- 4 volées de 3 flèches, 120 points au maximum. Une flèche au centre du 10 compte comme un X.
- Fin de partie : score, médaille (seuils propres à chaque niveau), détail des volées, place au
  classement.
- Commandes : souris, doigt (le viseur s'affiche au-dessus du doigt) ou clavier (espace pour
  tirer, flèches pour viser). Le son se coupe. Sur téléphone, le cadrage est resserré autour de la
  cible.

## Données

Un classement par niveau, partagé par tous les postes de ce Ianseo :
- `ModulesParameters` : `MpModule='earchery'`, `MpParameter='board_<niveau>'`,
  `MpTournament=0` ;
- `MpValue` = `{"v":1,"items":[…]}`, avec les 20 meilleurs scores ;
- le nom de la compétition ouverte est noté avec chaque score.

Le nom du joueur, le niveau et le réglage du son restent mémorisés dans le navigateur.

Les scores sont seulement vérifiés pour leur cohérence (0 à 120, nombre de 10 et de X) : c'est un
jeu, pas un classement officiel.

## Publier

`tools/package.sh /tmp` → `earchery-<version>.zip`, à déposer sur store.competplus.fr.
