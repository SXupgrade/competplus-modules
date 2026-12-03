# RGPD : refus de publication (module Ianseo)

Ianseo n'a rien pour l'archer qui **refuse que ses informations soient publiées**. Ce module :

1. marque ces archers, compétition par compétition ;
2. imprime les **listes et résultats d'Ianseo en PDF** avec ces archers anonymisés.

Installation : depuis Compet+ Store, ou en déposant le dossier `rgpd/` dans `Modules/Custom/`.
Menus : **Modules ▸ RGPD (refus de publication)**, **Participants ▸ RGPD : refus de publication
(module)** et, dans **Impressions**, les impressions anonymisées.

Droits, comme la fiche archer d'Ianseo : **Participants** (pEntries) en lecture pour voir, en
écriture pour changer un refus. Chaque impression demande le droit de l'impression d'Ianseo
correspondante (Participants, Qualification, Individuels, Équipes).

## Marquer un archer

La page liste les archers de la compétition ouverte, avec recherche (nom, licence, club) et filtre
(tous / refusent / publiés). Un interrupteur par archer ; deux boutons appliquent le refus, ou
l'autorisation, à tous les archers affichés.

Le refus est enregistré **comme Compet+ l'enregistre** (`core/services/entry-privacy.service.js`) :

| Table | MpModule | MpParameter | MpTournament | MpValue |
|---|---|---|---|---|
| `ModulesParameters` | `CompetPlusPrivacy` | `gdpr.optout.<EnId>` | la compétition | `1` refuse, `0` publié |

Une ligne par archer, donc Compet+, ce module et la Synchro Compet+ lisent et écrivent la même
chose sans s'écraser. L'ancienne forme (`optout.<EnId>`, globale ou de la compétition) est encore
lue ; quand on change l'archer ici, la ligne canonique est écrite et l'ancienne passe à `0`, comme
le fait la migration de Compet+.

## Impressions anonymisées

Les PDF sont **ceux d'Ianseo** : même fonction de données (`Common/OrisFunctions.php`), même mise en
page (`Common/pdf/chunks/`), mêmes filtres d'adresse (`&Session=`, `&Event[]=`…). Le module ne fait
que remplacer, pour chaque archer qui refuse :

- le nom par **« Archer #numéro »** (son numéro Ianseo, comme Compet+) ;
- le prénom, la licence, la date de naissance par du vide.

Le club, la catégorie, la cible, les scores et le classement restent : l'archer garde sa place.

| Impression | Données / mise en page d'Ianseo |
|---|---|
| Liste alphabétique | `getStartListAlphabetical` / `Alphabetical` — archers masqués regroupés sous « # » |
| Liste par départ et cible | `getStartList` / `StartList` |
| Liste par club | `getStartListByCountries` / `Country` — masqués en fin de club |
| Liste par catégorie | `getStartListCategory` / `Category` — masqués en fin de catégorie |
| Classement qualification par catégorie | `getDivClasIndividual` / `DivClasIndividual` |
| Classement qualification par épreuve | `getQualificationIndividual` / `QualIndividual` |
| Classement final individuel | `getRankingIndividual` / `RankIndividual` |
| Classement des équipes par catégorie | `getDivClasTeam` / `DivClasTeam` |
| Classement qualification des équipes | `getQualificationTeam` / `QualTeam` |
| Classement final des équipes | `getRankingTeams` / `RankTeam` |
| Liste des médaillés | `getMedalList` / `MedalList` |

Comment l'archer est reconnu (`lib/rgpd.php`, `rg_redact`) : les lignes de classement portent son
numéro (`id`) ; les listes n'en ont pas, il est alors reconnu par son nom (dans les deux ordres) et
sa licence quand les deux en ont une — deux archers en `999999` restent distincts. Seules les
lignes « personne » (avec un champ nom) sont touchées : équipes, clubs et épreuves jamais.

Les impressions du menu Impressions d'Ianseo **restent nominatives** (greffe, arbitrage). Pour
l'affichage, l'envoi aux clubs ou la publication, utiliser celles du module.

## Fichiers

- `index.php`, `assets/` : la page.
- `api.php` : `state` (archers, impressions), `set` (refus / autorisation, jeton de session).
- `print.php?r=…` : une impression anonymisée.
- `lib/rgpd.php` : stockage, reconnaissance et anonymisation.
- `tests/check.sh` : contrôles sans base (lecture des refus, anonymisation, regroupement).
- `tools/package.sh` : zip pour store.competplus.fr.
