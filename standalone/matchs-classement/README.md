# Matchs de classement (module Ianseo)

**Un clic** crée dans Ianseo toutes les épreuves de classement d'un tableau : les perdants de
chaque tour tirent pour leurs places, puis leurs propres perdants, et ainsi de suite jusqu'à la
dernière place. Seule information : l'épreuve « mère ».

Installation : depuis Compet+ Store, ou en déposant le dossier `matchs-classement/` dans
`Modules/Custom/`. Menus : **Modules ▸ Matchs de classement** et **Phases finales ▸ Matchs de
classement (module)** (individuel et équipes).

Droits, comme la liste des épreuves d'Ianseo : **Compétition ▸ Données** (cData) en lecture pour
voir, en écriture pour créer. Rien n'est modifiable quand la compétition est verrouillée.

## Utilisation

- Une carte par épreuve avec un tableau d'au moins 8 (individuelle ou par équipes) :
  - la barre des places : 1–4 se jouent dans le tableau lui-même (demies, petite finale, finale),
    chaque autre tranche de 4 places dans une épreuve de classement, **bleue** si elle existe,
    **hachurée** si elle est à créer ;
  - la liste des épreuves de classement : places, perdants de quel tour, code (✓ existe, + à créer).
- **Créer les N épreuves** crée celles qui manquent ; **Tout créer** le fait pour toutes les épreuves.
- **Retirer** supprime de Ianseo toutes les épreuves de classement d'une épreuve (après
  confirmation), avec leurs matchs, cibles et horaires.
- Ensuite, leurs phases se placent sur le terrain dans **Planif finales**, comme les autres.

Exemple, un tableau qui commence en 1/8 (16 archers) :

| Places | Épreuve créée | Qui y tire | Commence en |
|---|---|---|---|
| 5–8 | `S1HCL58` | perdants des 1/4 de S1HCL | 1/2 |
| 9–16 | `S1HCL916` | perdants des 1/8 de S1HCL | 1/4 |
| 13–16 | `S1HCL1316` | perdants des 1/4 de S1HCL916 | 1/2 |

Les 4 premières places de chaque épreuve se jouent dans son propre tableau (petite finale
comprise) : 7–8, 11–12, 15–16 n'ont pas besoin d'épreuve à part.

## Ce qui est écrit dans Ianseo

Exactement ce qu'on ferait à la main dans **Phases finales ▸ Liste des épreuves**, avec les règles
d'Ianseo pour faire descendre les perdants (`moveToNextPhaseLoosers`) :

- une épreuve par tranche de places (`Events`), qui reprend tous les réglages de sa mère (blason,
  distance, sets ou cumul, volées, flèches, archers par cible…) avec : épreuve parente
  (`EvCodeParent`), branche des perdants, première phase = le tour qui suit, nombre de qualifiés,
  place du vainqueur (`EvWinnerFinalRank`), sans médailles ;
- ses catégories (`EventClass`, celles de la mère), sa grille (`Finals` / `TeamFinals`) et, en
  individuel, ses archers (`Individuals`, par la fonction d'Ianseo) ;
- les perdants des tours **déjà tirés** y descendent aussitôt, par les fonctions d'Ianseo ; ceux
  des tours suivants y descendent d'eux-mêmes quand Ianseo passe le tour.

Une épreuve de classement **déjà créée à la main** (même mère, même premier tour) est gardée,
quel que soit son code : seules les manquantes sont créées. Le code d'une nouvelle épreuve est le
code de la mère suivi des places (`S1HCL916`), raccourci à 10 caractères, avec une lettre en plus
s'il est déjà pris.

Limite d'Ianseo : dans un tableau en 1/12, 1/14, 1/24 ou 1/48, les perdants du premier tour n'ont
pas de match de classement (Ianseo ne sait pas les faire descendre) ; la barre les montre en gris.

Le module ne garde rien à lui : rien à convertir d'une version à l'autre.

## Développement

- `tests/check.sh` : syntaxe et règles sans base de données (tours concernés, places, codes,
  épreuves existantes gardées).
- `tools/package.sh [dossier]` : construit `matchs-classement-<version>.zip` (un seul dossier
  racine, sans `tools/` ni `tests/`, avec `LICENSE` et `NOTICE`).
