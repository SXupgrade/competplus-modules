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
1. **Tarifs**, proposés d'après l'âge des classes d'Ianseo :
   - Jeune, 8 € : classes entre 1 et 19 ans ;
   - Adulte, 10 € : classes à partir de 20 ans ;
   - un tarif à 8 € au nom de chaque classe qui chevauche les deux, comme Découverte (1 à 127 ans).

   Une réduction pour chaque départ supplémentaire peut s'y ajouter.
2. **Pièces à l'accueil.**
3. **Factures** (organisateur pré-rempli avec le club organisateur d'Ianseo).

## Écrans

| Onglet | Rôle |
|---|---|
| Guichet | Liste des clubs avec leur reste dû. Pour un club : chaque archer, ses départs (cochables un par un), présence, pièces, exonération, facture. Encaissement en bas : moyen de paiement, référence, montant. |
| Tarifs et réglages | Tarifs dégressifs, pièces à vérifier, organisateur et numérotation des factures. |
| Bilan | Synthèse, par moyen de paiement, par tarif et rang, par club, journal (avec annulation), factures émises. Export CSV et PDF. |

## Règles de calcul (identiques à Compet+)

- Un archer correspond à une licence (`EnCode`). Ses départs sont rangés dans l'ordre du tir. Le
  1er départ coûte le 1er prix de son tarif, le 2e le 2e prix, etc. Le dernier prix vaut pour les
  suivants. Un changement d'arc ne remet pas le compte à zéro.
- Un tarif s'applique selon l'arme, la classe et la catégorie d'âge. `U18*` désigne toutes les
  classes qui commencent par U18. Le tarif le plus précis l'emporte. Sans tarif, le prix vient de la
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
