# Archers étrangers (module Ianseo)

Range les **archers sans licence FFTA** (étrangers surtout) dans la **table de consultation de leur
pays** (LUX, BEL, GER…). Chaque archer a sa vraie licence de son pays, ou un numéro unique proposé
par le module (`LUX0001`, `LUX0002`…).

Ce que ça change :
- Dans Ianseo, quand on ajoute l'archer à une compétition, on choisit son pays comme « Table de
  consultation », on tape sa licence, et Ianseo remplit nom, prénom, sexe, club, arme et catégorie.
- Pour l'export FFTA, Ianseo écrit `999999` dans la colonne licence de tout archer dont la table
  n'est pas France. Comme chacun a sa propre licence dans Ianseo, aucun n'est écarté. Avec un
  `999999` commun, l'export les prenait pour un seul archer et n'en gardait qu'un par départ.

Installation : depuis Compet+ Store, ou en déposant le dossier `archers-etrangers/` dans
`Modules/Custom/`. Menus : **Modules ▸ Archers étrangers** et **Participants ▸ Archers étrangers
(module)**.

Droits, comme la fiche archer d'Ianseo : **Participants** (pEntries) en lecture pour voir, en
écriture pour ajouter, modifier, retirer ou convertir. La conversion des archers d'une compétition
respecte le verrou des participants d'Ianseo.

## Dans la compétition ouverte

La page liste les archers de la compétition :
- avec une **licence générique** (`999999`, `9999999`…, ou vide) ;
- ou **sans table de consultation** (la ligne vide d'Ianseo).

Pour chacun : son pays (deviné quand le nom du club contient « Luxembourg », « Lux », « Belgique »…,
et alors coché d'office) et sa licence dans son pays si on la connaît. Le bouton **Mettre N
archer(s) dans la table de leur pays** :
- ajoute chaque archer à la table de son pays, avec un numéro unique si la licence est laissée vide ;
- met dans sa fiche Ianseo cette licence et ce pays comme table de consultation. Rien d'autre ne
  change dans la fiche.

Tout est vérifié avant d'écrire : si une ligne est refusée (licence déjà prise…), aucune n'est
modifiée. Un archer qui garde un vrai numéro dans la table vide (par exemple `LUX001`) le garde
par défaut.

## Archers dans les tables étrangères

La liste de tous les archers du module, toutes compétitions confondues, car les tables de
consultation d'Ianseo sont communes. On peut :
- **ajouter** un archer : pays, licence (numéro unique ou sa licence), nom, prénom, sexe, date de
  naissance, club (nom, code calculé si vide), arme et catégorie (listes de la compétition ouverte,
  sinon saisie libre) ;
- le **modifier** (un numéro unique est gardé) ou le **retirer**. Les compétitions où il est déjà
  inscrit ne changent pas.

Refusés : le pays FRA (les Français sont dans la table FFTA), un numéro générique comme licence,
une licence déjà utilisée dans ce pays (dans le module ou dans la table d'Ianseo).

## Mise à jour des tables de consultation d'Ianseo

Pour les pays dont Ianseo télécharge une table officielle (GBR, ITA, SWE…), sa « mise à jour des
tables » vide tout le pays avant de le recharger. Le module garde sa propre liste
(`ModulesParameters`, module `ArchersEtrangers`, compétition 0) et remet les archers manquants à
chaque ouverture de sa page, avec un message qui le dit. Le formulaire prévient quand le pays
choisi a une table officielle. Pour les autres pays (LUX, BEL…), Ianseo ne touche pas à la table.

## Limite connue

Ianseo n'a pas de nom français pour la plupart de ces pays. Dans sa liste « Table de
consultation », il les affiche entre crochets, par exemple `[[LUE-LUX]@[fr]@[Tournament]]`. C'est
bien la table LUX : seul le libellé manque, le module ne peut pas l'ajouter sans modifier Ianseo.

## Ce que le module écrit dans Ianseo

- `LookUpEntries` : une ligne par archer (`LueIocCode` = pays, `LueCode` = licence,
  `LueDefault` = 1), retirée quand on retire l'archer ;
- `Entries` (conversion seulement) : `EnCode` et `EnIocCode` des archers cochés ;
- `ModulesParameters` : la liste du module.

## Tests

`tests/check.sh` : syntaxe PHP et JS, et les règles sans base de données (codes pays, licences,
numéros uniques, code club, pays deviné, ligne écrite pour Ianseo). Essai complet dans un Ianseo de
test, sur une vraie compétition 18 m avec 15 archers luxembourgeois en `999999` :
- conversion des 15 en un clic, dont une vraie licence ;
- export FFTA d'Ianseo sans modification : 2 lignes `999999` avant, 15 après, 98 archers en tout ;
- fiche Ianseo remplie depuis la table BEL ;
- table LUX vidée à la main, remise par le module à la réouverture ;
- modification, retrait, doublon refusé.

## Paquet

`tools/package.sh [dossier]` construit `archers-etrangers-<version>.zip` (dossier racine
`archers-etrangers/`, sans `tools/` ni `tests/`).
