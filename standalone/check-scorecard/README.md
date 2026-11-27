# Contrôle des feuilles de marque (`check-scorecard`) — module Ianseo autonome

Module du Compet+ Store, installé tel quel dans `Modules/Custom/check-scorecard/`. Il remplace
`modules/check-scorecard` de `competplus-modules`, sans le socle commun.

## Pour l'utilisateur

- Choix du **départ**, puis de **ce que l'on vérifie** :
  - **Feuille complète** : un clic valide toute la feuille ;
  - **Distance 1 · 18m**, **Distance 2**… : la liste, l'avancement et le bouton « Valider » ne
    portent que sur cette distance, c'est la manière habituelle de contrôler.
  - Quand toutes les distances d'une feuille sont validées, le total l'est aussi, et la feuille
    est « Vérifiée ».
- Recherche (nom, club, cible) et filtres « À vérifier / Vérifiées / Toutes ». Le départ et le
  mode choisis sont mémorisés sur le poste.
- Barre d'avancement : « 42 / 64 feuilles vérifiées ».
- Une ligne par archer : cible, nom, catégorie et club, score de chaque distance, total.
  - Le bouton **Valider la feuille** valide toute la feuille ; « Annuler » revient en arrière.
  - Un clic sur la ligne ouvre le détail : flèches volée par volée avec le total de chaque volée,
    nombre de 10 et de 9, et une validation séparée pour chaque distance et pour le total.
- Actualisation discrète toutes les minutes, pendant que les scores continuent d'arriver.
- Sans droit d'écriture sur ce poste, l'écran reste consultable.

## Données

Rien de propre au module : il lit les scores de Ianseo et écrit uniquement
`Qualifications.QuConfirm`, le marqueur de validation de Ianseo :
- bit 0 : total validé ;
- bit d : distance d validée ;
- feuille « vérifiée » : bit 0 et toutes les distances à 1.

Requêtes reprises de `api/ianseo/check-scorecard.service.php` (0.2.0).

## Accès

`checkFullACL(AclQualification, '', …)` : lecture pour consulter, lecture-écriture pour valider.

## Publier

`tools/package.sh /tmp` → `check-scorecard-<version>.zip`, à déposer sur store.competplus.fr.
