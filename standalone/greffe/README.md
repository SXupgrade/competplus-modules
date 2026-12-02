# Greffe (module Ianseo)

La greffe d'une compétition dans Ianseo, sans Compet+ :
- encaisser les engagements par club, par archer ou départ par départ ;
- accueillir les archers ;
- sortir le bilan financier.

Elle partage **la même caisse** que l'écran Greffe de Compet+ et la greffe de Quiver+. Les trois
outils peuvent servir en même temps sur une même compétition.

Installation : depuis Compet+ Store, ou en déposant le dossier `greffe/` dans `Modules/Custom/`.
Menu **Modules ▸ Greffe**.

## Mise en route

À la première ouverture, si la compétition n'a aucun tarif, un assistant en trois étapes s'ouvre.
On peut le relancer depuis « Tarifs et réglages ».
1. **Tarifs**, d'après l'**âge de début** des classes d'Ianseo (`ClAgeFrom`). La fin d'une classe
   varie selon la période de la saison (U21 jusqu'à 19 ou 20 ans), son début non. Proposition :
   - Jeune, 8 € : classes qui débutent à 18 ans ou avant, Découverte 1–127 comprise ;
   - Adulte, 10 € : classes qui débutent à 19 ans ou après.

   Une réduction pour chaque départ supplémentaire peut s'y ajouter. D'autres tarifs « de … à …
   ans » s'ajoutent : le plus étroit l'emporte en cas de chevauchement.
2. **Pièces à l'accueil.**
3. **Factures** (organisateur pré-rempli avec le club organisateur d'Ianseo).

## Écrans

| Onglet | Rôle |
|---|---|
| Guichet | À gauche, les clubs ou les archers de A à Z, filtrables par départ. À droite, les archers du club, ou la sélection (plusieurs clubs possibles), avec leurs départs cochables un par un, la présence, les pièces, l'exonération et la facture. Encaissement en bas : moyen de paiement, référence, montant. Un même encaissement peut régler des archers de clubs différents. Option « Encaisser = présent ». |
| Tarifs et réglages | Tarifs dégressifs, pièces à vérifier, organisateur et numérotation des factures. |
| Bilan | Synthèse, par moyen de paiement, par tarif et rang, par club, journal (avec annulation), factures émises. Export CSV et PDF. |

## Règles de calcul (identiques à Compet+)

- Un archer correspond à une licence (`EnCode`). Ses départs sont rangés dans l'ordre du tir. Le
  1er départ coûte le 1er prix de son tarif, le 2e le 2e prix, etc. Le dernier prix vaut pour les
  suivants. Un changement d'arc ne remet pas le compte à zéro.
- Un tarif s'applique selon l'arme et la classe. Les classes viennent soit de bornes sur l'âge de
  début de classe (recalculées à chaque enregistrement), soit d'une liste de codes ; `U18*`
  désigne toutes les classes qui commencent par U18. Le tarif le plus précis l'emporte. Sans tarif, le prix vient de la
  grille Ianseo (*Accréditation › Tarifs*).
- Un paiement est réparti **départ par départ** (`allocations[].entryId`). Ianseo marque « payé »
  (AccEntries, opération 3) chaque départ réglé. Les paiements plus anciens, sans départ précisé,
  remplissent les départs dans l'ordre.
- Ce qu'un club paie au-delà du dû devient un avoir du club. Ce qu'un archer paie en trop devient
  son avoir.

## Données

| Où | Quoi |
|---|---|
| `ModulesParameters`, module `CompetPlusGreffe`, par compétition | `cfg` (réglages), `p.<licence>` (accueil, pièces, note), `pay.<id>` (paiements), `inv.seq` / `inv.<n>` (factures) — JSON, format de Compet+ |
| `AccEntries` | opération 1 = accueilli, opération 3 = payé (une ligne par départ) |
| `Entries.EnPays` | 0 = exonéré (« gratuit » dans Ianseo) |

## Fichiers

| Fichier | Rôle |
|---|---|
| `menu.php` | entrée **Modules ▸ Greffe** |
| `index.php` | page, dans le gabarit d'Ianseo |
| `api.php` | actions JSON : `desk`, `pay`, `cancel`, `checkin`, `document`, `note`, `exempt`, `config`, `invoice` (GET + jeton de session, comme les autres modules) |
| `export.php` | `report-csv`, `report-pdf`, `invoice&n=` |
| `lib/greffe.php` | lecture et écriture des données |
| `lib/Ledger.php` | calcul des montants, **copie** de `api/v1/features/greffe/Ledger.php` de Compet+ (seul l'espace de noms change) |
| `tools/sync-ledger.sh <competplus>` | recopie le calcul depuis un checkout Compet+ |
| `tests/check-ledger.sh <competplus>` | échoue si la copie a dérivé |
| `tools/package.sh` | construit `greffe-<version>.zip` pour store.competplus.fr |

**Quand le calcul de la greffe change dans Compet+** (`core/engine/greffe-pricing.js` et
`api/v1/features/greffe/Ledger.php`, tenus identiques par `tests/greffe/greffe-ledger.parity.test.js`),
lancez `tools/sync-ledger.sh` puis publiez une nouvelle version du module.

## Hors de ce module

La synchronisation avec inscriptions.competplus.fr (tarifs, paiements en ligne) n'est pas faite
ici. Elle viendra dans un module de synchronisation à part, lançable par cron.
