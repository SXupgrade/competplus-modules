# Records (`records`) — module Ianseo autonome

Module du Compet+ Store, installé tel quel dans `Modules/Custom/records/`. Il remplace
`modules/records` de `competplus-modules`, sans le socle commun, et réutilise le catalogue déjà
importé : les tables sont celles de Ianseo.

## Pour l'utilisateur

**Ce concours**
1. Cochez les listes de records à suivre, puis « Enregistrer ce choix ». Les records de ces listes
   sont copiés pour la compétition et servent aussi aux impressions de records de Ianseo.
2. « Rechercher les records battus » : chaque record battu s'affiche, avec son nouveau score et
   l'ancien record.
3. « Mettre à jour mes listes avec ces nouveaux records » reporte ces records dans vos listes
   permanentes.

**Mes listes de records**
- Créer, renommer ou supprimer une liste, par exemple « Records du club » ou « Records
  régionaux ».
- Ajouter, modifier ou supprimer un record, et rechercher dans la liste.
- Importer un fichier CSV ou JSON. Le modèle est téléchargeable, et un aperçu signale les lignes
  ignorées. L'envoi se fait par lots de 10.
- Télécharger la liste en CSV : même format que l'import, donc rechargeable tel quel.

## Données (tables natives de Ianseo)

| Notion affichée | Table Ianseo |
|---|---|
| liste de records | `RecAreas` |
| records d'une liste (permanents) | `RecTournament` avec `RtTournament = 0` |
| records suivis pour un concours | `RecTournament` avec `RtTournament = <id>`, `TourRecords` |
| records battus | `RecBroken` |

`lib/records.php` est généré à partir de `api/ianseo/records.service.php` (0.3.0) : mêmes
requêtes, même format `RtRecExtra` lu par `OrisStatRecStanding.php` et `OrisStatRecBroken.php`.
Une correction a été ajoutée : un import ou un enregistrement ne renomme plus une liste
existante. La 0.3.0 la renommait avec son code.

Format CSV : `recordCode;recordLabel;category;categoryName;total;maxScore;tieBreaker;holderName;holderClubOrCountry;place;date;isTeam;isMixed;isPara`.
La colonne `category` doit correspondre au code d'épreuve Ianseo (`Events.EvCode`).

## Accès

`checkFullACL(AclModules, 'modGeneric', …)` : lecture pour consulter, lecture-écriture pour
modifier.

## Publier

`tools/package.sh /tmp` → `records-<version>.zip`, à déposer sur store.competplus.fr.
