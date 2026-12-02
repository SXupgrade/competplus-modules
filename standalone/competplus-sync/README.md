# Synchro Compet+ (module Ianseo)

Relie une compétition Ianseo à **inscriptions.competplus.fr** et **resultats.competplus.fr**, et
prépare l'installation pour **Quiver+**. Les jetons se collent une fois ; chaque flux part ensuite à
la main ou tout seul.

Installation : depuis Compet+ Store, ou en déposant le dossier `competplus-sync/` dans
`Modules/Custom/`. Menu **Modules ▸ Synchro Compet+**. Droit : Compétition (`cData`), en écriture
pour modifier ; l'import demande aussi le droit Participants.

## Liaisons

| Site | Jeton | Où le trouver |
|---|---|---|
| inscriptions.competplus.fr | code de synchro de la compétition | espace organisateur, onglet « Synchronisations » |
| resultats.competplus.fr | jeton de publication | espace organisateur de resultats, ou « Publier depuis inscriptions » |

- Un jeton n'est enregistré qu'après avoir été accepté par le site, qui renvoie ce qu'il désigne
  (« 25M Salle de Barcelonnette, 2 départs, 112 inscrits dont 104 acceptés »).
- **Partagés avec Compet+** : mêmes emplacements que Compet+ (`ModulesParameters`, module
  `CompetPlus`, `inscriptionsSync.code.<compétition>` et `resultsSync.token.<compétition>`). Un
  jeton saisi d'un côté sert aussi de l'autre.

## Flux

| Flux | Ce qu'il fait | Automatique |
|---|---|---|
| Inscriptions → Ianseo | Aperçu puis import des inscrits acceptés | toutes les N minutes : nouveaux inscrits et départs manquants seulement |
| Cibles → inscriptions | Affectations des cibles (« 04B »), par inscription liée, sinon par licence et départ | vérifie toutes les N minutes, n'envoie que si elles ont changé |
| Paiements ↔ inscriptions | Paiements en ligne repris dans la caisse de la Greffe ; archers réglés à la Greffe envoyés | toutes les N minutes (module Greffe requis) |
| Résultats → resultats.competplus.fr | Épreuves, participants, cibles, scores par distance, rangs | toutes les N minutes, seulement si quelque chose a changé |

### Import : les règles

Ce sont celles de Compet+ (`core/services/inscriptions-import.mapper.js`) :
- seules les inscriptions **acceptées** sont importées, et une licence est obligatoire ;
- la classe vient de « catégorie + sexe » (`S1` + femme → `S1F`), sinon de la première classe qui
  commence par la catégorie ; l'arme doit exister dans la compétition Ianseo ;
- les départs se correspondent dans l'ordre (1er départ d'inscriptions → départ 1 d'Ianseo). Un
  départ qui manque dans Ianseo est créé, avec les distances du départ 1 ;
- l'épreuve choisie en ligne règle la participation (qualification, duels) ;
- l'identité vient d'abord de la base des licences d'Ianseo, sinon de l'inscription. Le club vient
  de la base des licences, sinon d'un club de la compétition qui porte le même nom (casse, accents
  et apostrophes ignorés) ;
- la place choisie en ligne et publiée est reprise pour un nouvel archer, si elle est libre ;
- l'écriture passe par `saveField()` d'Ianseo, comme sa grille Participants (contrôles de
  catégorie, statut de licence, recalcul des classements) ;
- le refus de publication des résultats exprimé en ligne est enregistré comme le fait Compet+
  (`CompetPlusPrivacy`).

**Le jour du concours, Ianseo fait foi.**
- Un **nouvel inscrit** est ajouté, même en automatique.
- Un **changement** sur un archer déjà dans Ianseo (arme, catégorie, départ) attend une coche dans
  l'onglet Synchroniser. Un changement de départ libère la cible.
- Une **annulation** est seulement signalée : rien n'est jamais supprimé d'Ianseo.
- Un même archer est reconnu par le lien créé à l'import, sinon par sa licence et son départ, sinon
  par sa licence seule s'il n'a qu'une inscription d'un côté et une entrée de l'autre.

### Paiements

- Un paiement en ligne n'est repris dans la Greffe qu'à hauteur de ce que l'archer doit encore :
  un paiement envoyé depuis la Greffe revient marqué « payé » en ligne et ne compte pas deux fois.
  Chaque paiement en ligne n'est repris qu'une fois (`externalId` `insc:e:<inscription>` ou
  `insc:g:<paiement de club>`, comme Compet+).
- Côté inscriptions, l'envoi ne fait qu'ajouter : une inscription déjà payée n'est jamais remise à
  « non payé ».

### Résultats

Même contenu que la publication de Compet+ (`core/services/results-publish.mapper.js`) :
- une épreuve par épreuve Ianseo, sous son nom. Un archer qui n'est dans aucune épreuve est
  regroupé par classe et arme ;
- seuls les archers qui participent au classement ;
- le rang de l'épreuve (`IndRank`), sinon celui de la classe ;
- les scores par distance quand le départ en a deux ou plus ;
- un archer qui a refusé la publication part en « Archer #n », sans licence.

Les phases finales viendront dans une prochaine version.

## Tâche planifiée

Pour les envois automatiques sans laisser la page ouverte :

```
* * * * * php /chemin/vers/ianseo/Modules/Custom/competplus-sync/sync.php
```

ou, pour un hébergement sans cron, l'adresse avec clé secrète affichée dans l'onglet Liaisons
(`sync.php?key=…`), à appeler par un service de « cron en ligne ».
- La tâche ouvre chaque compétition comme le fait Ianseo, ne lance que les flux arrivés à
  échéance et ne tourne jamais deux fois en même temps.
- Options en ligne de commande : `--tour=<n°>` pour une seule compétition, `--force` pour tout
  lancer tout de suite.
- Sans tâche planifiée, la page du module ouverte fait le même travail chaque minute.

## Quiver+

Quiver+ parle à **Compet+** (appairage, rôles, saisie des scores, greffe). L'onglet Quiver+
vérifie que tout est prêt et y mène :
1. Compet+ installé sur ce Ianseo (sinon lien vers Compet+ Store) ;
2. installation identifiée sur un compte Compet+ (Compet+, Réglages, Licence) ;
3. adresse à donner aux téléphones.

Les QR codes d'appairage se créent dans Compet+, écran Équipe & appareils.

## Données

| Où | Quoi |
|---|---|
| `ModulesParameters` `CompetPlus` / `inscriptionsSync.code.<id>`, `resultsSync.token.<id>` (compétition 0) | jetons, partagés avec Compet+ |
| `ModulesParameters` `CompetPlusSync`, compétition 0 | `urls` (autres serveurs, pour des essais), `cronKey`, `cronSeen` |
| `ModulesParameters` `CompetPlusSync`, par compétition | `cfg` (flux automatiques), `state` (derniers envois, en attente), `links` (archer Ianseo ↔ inscription), `log` (200 dernières lignes) |

## Testé

Contre inscriptions et resultats lancés en local depuis le dépôt `competplus-platform`
(`scripts/local-dev`), sur une compétition salle à 2 départs :
- import avec aperçu, changement de départ, annulation, nouvel inscrit ajouté par la tâche
  planifiée ;
- cibles relues côté inscriptions ;
- résultats relus côté resultats ;
- paiements dans les deux sens, sans doublon au second passage.

## Fichiers

| Fichier | Rôle |
|---|---|
| `lib/core.php` | Réglages, jetons, journal, HTTP. |
| `lib/inscriptions.php` | Import, cibles, paiements. |
| `lib/results.php` | Publication des résultats. |
| `lib/runner.php` | Flux automatiques arrivés à échéance. |
| `lib/quiver.php` | État de Compet+ pour Quiver+. |
| `sync.php` | Tâche planifiée (cron ou adresse à clé). |
| `api.php`, `index.php`, `assets/` | Écran. |
| `tests/check.sh` | Syntaxe et règles de correspondance de l'import. |
| `tools/package.sh` | Construit `competplus-sync-<version>.zip` pour le store. |
