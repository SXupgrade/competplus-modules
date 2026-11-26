# Tirage au sort (`toss`) — module Ianseo autonome

Premier module sorti de `competplus-modules` pour le **Compet+ Store** : un module indépendant,
sans code commun, qui s'installe tel quel dans `Modules/Custom/toss/`.

Destiné à devenir son propre dépôt (`competplus-module-toss`). En attendant, il vit ici, dans
`standalone/toss/`.

## Fonctions

- Pile ou face, ou tirage parmi une liste (2 à 256 options).
- Tirage scellé avant d'être révélé (engagement SHA-256, puis révélation). C'est le même algorithme
  que `modules/toss/domain/toss.provablyFair.js` : les preuves restent compatibles.
- Historique des tirages révélés, conservé **dans Ianseo**, par compétition :
  - avant, il était dans le navigateur (`localStorage`) ;
  - avant d'enregistrer un tirage, le serveur le recalcule entièrement et refuse une preuve
    modifiée.
- Vérification d'une preuve exportée par le serveur, sans faire confiance au navigateur.
- Fonctionne sur un Ianseo servi en `http` sur le réseau du club : quand `crypto.subtle` est
  indisponible, une implémentation SHA-256 en JavaScript pur prend le relais.

## Fichiers

| Fichier | Rôle |
|---|---|
| `menu.php` | entrée **Modules ▸ Tirage au sort** (clé `$ret['MODS']`) |
| `index.php` | page, dans le gabarit de Ianseo |
| `api.php` | `history`, `save` (preuve vérifiée), `verify`, `clear` — en GET, avec un jeton de session pour les écritures |
| `lib/toss.php` | stockage `ModulesParameters`, JSON canonique, vérification d'une preuve |
| `upgrade.php` | point d'entrée appelé par competplus-store après chaque installation ou mise à jour |
| `assets/` | interface (JS sans dépendance, CSS limité à `.toss`) |
| `tools/package.sh` | construit `toss-<version>.zip` pour store.competplus.fr (non livré) |
| `tests/run.php` | test hors ligne de la vérification, sur de vraies preuves produites par le navigateur (non livré) |

## Données

Une seule ligne de `ModulesParameters` par compétition :

| Colonne | Valeur |
|---|---|
| `MpModule` | `toss` |
| `MpParameter` | `history` |
| `MpTournament` | id de la compétition ouverte (`0` hors compétition) |
| `MpValue` | `{"v":1,"items":[preuve, …]}` (50 dernières) |

L'écriture passe par du SQL direct, comme le recommande la convention du store.

## Accès

`checkFullACL(AclModules, 'modGeneric', AclReadOnly)`, comme les autres modules de Ianseo.

## Publier une version

```bash
standalone/toss/tools/package.sh /tmp   # → /tmp/toss-<version>.zip
```

Puis, sur store.competplus.fr : **Publier un module ▸ Tirage au sort ▸ Déposer une version**.
