# Result'Anseo (module Ianseo)

L'ergonomie des anciens logiciels de résultats des clubs, branchée sur Ianseo :
- menu à gauche par étape (Pré-compétition, Compétition, Post-compétition, Outils) ;
- grandes tuiles et tableaux denses ;
- raccourcis F4 (nouveau), F5 (modifier), F6 (supprimer), F10 ou Échap (fermer), double-clic pour
  ouvrir une fiche.

Tout ce que le module saisit est écrit **dans Ianseo**, autant que possible par les fonctions
d'Ianseo elles-mêmes. On peut donc passer librement d'un écran Result'Anseo à un écran Ianseo, ou à
Compet+. Le module ne garde aucune donnée à lui.

Installation : depuis Compet+ Store, ou en déposant le dossier `resultanseo/` dans
`Modules/Custom/`.

**Menu.** Le module a sa propre entrée **Result'Anseo** dans la barre de menus d'Ianseo. Elle propose
Accueil puis quatre sous-menus, comme le menu de gauche du module : Pré-compétition, Compétition,
Post-compétition, Outils. Chaque écran s'ouvre directement (`index.php?v=entries`, `?v=score`…) ;
les entrées marquées ↗ ouvrent l'écran d'Ianseo. Sans compétition ouverte, seule l'entrée Concours
apparaît.

**Ouvrir une compétition** depuis l'écran Concours passe par l'ouverture d'Ianseo
(`Common/TourOn.php`, avec ses contrôles) et revient dans Result'Anseo, compétition ouverte : sur
Accueil si aucune n'était ouverte, sur Concours si l'on change de compétition.

## Écrans

| Menu | Rôle | Écrit dans Ianseo |
|---|---|---|
| Accueil | Tuiles et situation par départ (engagés, placés, scores). | — |
| Concours | Fiche de la compétition (titre, lieu, dates, club organisateur), départs (nom, cibles, archers par cible, 1re cible). Liste des compétitions pour en ouvrir une autre ; « Nouveau » ouvre la création d'Ianseo (règles FR). | `Tournament`, `Session` par `updateSession()` d'Ianseo |
| Jury – Arbitres – Entraîneurs | Tableau et fiche, recherche dans la base des licences. | `TournamentInvolved` |
| Engagements | Tableau filtrable (recherche, départ) et fiche : recherche par licence ou par nom dans la base FFTA d'Ianseo, catégorie proposée selon l'âge, départ, cible, blason. « Enregistrer et nouveau » garde le départ et le club. | `Entries`, `Qualifications`, `Countries` par `saveField()` d'Ianseo, comme sa grille Participants |
| Gén. cibles | Par départ : **réaffectation** (place ceux qui n'ont pas de cible) ou **génération** (replace tout le monde ; confirmation si des scores existent). Une cible réunit une même distance sur un même blason, et les clubs y sont mélangés. | `Qualifications` |
| Affect. cibles | Arbre des archers du départ, grille des cibles 01A… : on clique un archer, puis sa place. Si la place est prise, les deux archers échangent. | `Qualifications` |
| Saisie résultat | Cible après cible, au clavier : pour chaque archer et chaque distance, le score, le nombre de 10 et de 9. Entrée passe au champ suivant ; sur le dernier champ, elle enregistre et passe à la cible suivante. Contrôles d'Ianseo : maximum par distance, nombre de flèches. | `Qualifications`, puis recalcul des classements d'Ianseo |
| Tireurs à égalité | Archers d'une même **épreuve** Ianseo à égalité de score, de 10 et de 9. « Corriger la saisie » ouvre leur cible. | — |
| Édition classement | Par **épreuve** Ianseo (Compétition › Épreuves : une épreuve peut réunir plusieurs classes, par exemple « U13-U15 Femme Arc à Poulies »), avec la catégorie de chaque archer. Général, régional ou départemental (code club FFTA : 2 chiffres de région, puis 2 de département), départs, N premiers, épreuves. À l'écran, en PDF (style des impressions Ianseo) ou en CSV. | — |
| Listes | Boutons vers les impressions d'Ianseo (listes, fiches de marque, classements) et, si le module Greffe est installé, vers son bilan. | — |
| Liens ↗ | Fiches de marque, phases finales, fichier FFTA, sauvegarde, restauration, suppression, base des licences, clubs, disciplines et catégories, distances : ouvrent l'écran Ianseo. | — |

**Greffe.** Si le module Greffe est installé, la fiche d'engagement affiche le tarif et ce qui
reste à payer, avec un lien « Encaisser » ; le tableau des engagements a une colonne Greffe.
Sans le module, ou sans tarif, rien ne s'affiche. Result'Anseo ne touche pas à la caisse.

## Ce qu'Ianseo fait à la place du module

- **Catégories.** `saveField()` vérifie qu'une catégorie est valide pour l'âge (année de fin de la
  compétition moins année de naissance), le sexe et l'arme. Si elle ne l'est pas, Ianseo vide la
  catégorie : la fiche le dit et reste ouverte pour la corriger.
- **Licences.** Le statut de la licence vient de la base FFTA d'Ianseo (`LookUpEntries`), comme
  dans Ianseo. Une licence non valide est signalée dans la recherche.
- **Classements.** Après chaque saisie de scores, le module enchaîne les mêmes calculs que l'écran
  de saisie d'Ianseo (`Qualification/UpdateQuals.php`) : `CalcQualRank` par distance et au total,
  `MakeTeams`, rangs absolus individuels et par équipe, remise à zéro des barrages concernés.
  Une seule fois par cible enregistrée.

## Droits et verrous

Chaque écriture demande le droit Ianseo correspondant, en lecture-écriture :
- Compétition (`cData`) : fiche concours, jury ;
- Participants (`pEntries`) : engagements ;
- Participants (`pTarget`) : cibles ;
- Qualifications : scores.

Les verrous de la compétition (Compétition ▸ Verrouillage) sont respectés : inscriptions,
qualifications et informations de la compétition. Sans le droit, l'écran passe en lecture seule.

## Classements

- Les épreuves et leurs archers viennent d'Ianseo : `Events` (épreuves individuelles, dans l'ordre
  d'Ianseo) et `Individuals` (archers de chaque épreuve, tenus à jour par Ianseo d'après
  Compétition › Épreuves).
- Classement général d'une épreuve entière, tous départs : le rang est celui d'Ianseo
  (`IndRank`), qui tient compte de ses départages et barrages.
- Dès qu'un filtre restreint la liste (région, département, départs) : les rangs sont recalculés
  dans la sélection, au score, puis aux 10, puis aux 9 ; une égalité sur les trois donne le même
  rang.
- **Tirs hors épreuve** (option cochée par défaut) : les archers dont la participation aux
  épreuves individuelles est à « non » dans Ianseo (`EnIndFEvent = 0`, Participants ›
  Participation aux épreuves) tirent mais ne sont pas dans l'épreuve. Ils sont listés **à la fin**,
  après toutes les épreuves, sous le **nom de l'épreuve** de leur arme et de leur classe, avec la
  mention « hors épreuve », classés entre eux. L'épreuve est trouvée par la même règle qu'Ianseo
  (`EventClass` : arme, classe, sous-classe). Une licence qu'Ianseo écarte des épreuves (statut)
  est traitée de la même façon.
- Un engagement dont l'arme et la classe ne correspondent à aucune épreuve n'apparaît pas ; l'écran
  et le PDF l'indiquent.

## Points techniques

- `QuTargetNo` est écrit au format de l'écran glisser-déposer d'Ianseo :
  `CONCAT(départ, LPAD(cible, 3, '0'), lettre)`, par exemple `1004B`.
- La création d'un engagement suit `Participants/saveRow.php` d'Ianseo, mais remplit `EnIocCode`.
  La version d'Ianseo testée écrit `EnIocTable`, une colonne qui n'existe pas.
- Ianseo lit et écrit par deux connexions différentes : il n'y a pas de transaction. Un nouvel
  archer dont l'enregistrement échoue en cours de route est supprimé (`deleteArcher()` d'Ianseo).
  La cible est vérifiée avant toute écriture.
- `CreateTourSession()`, appelé après la modification de la fiche concours pour rafraîchir
  l'en-tête d'Ianseo, vide la session PHP. Le module remet ensuite les clés qu'elle a retirées
  (jetons de ce module et des autres).
- Écritures en GET avec un jeton de session, données en JSON base64url, comme les autres modules
  (pare-feu des hébergeurs mutualisés).

## Pas encore dans cette version

Prévu pour la V2 :
- intégration Excel (.xlsx et .csv, avec aperçu) ;
- écran Licences ;
- équipes (afficher les équipes d'Ianseo et en changer la composition).

Hors périmètre, comme convenu : la saisie des duels et des sets, le score d'équipe saisi à la
main, la publication web.

## Fichiers

| Fichier | Rôle |
|---|---|
| `index.php` | Page dans Ianseo (droit de lecture Participants). |
| `api.php` | Actions JSON (`state`, `lookup`, `saveEntry`, `deleteEntry`, `saveStaff`, `deleteStaff`, `saveTournament`, `place`, `generate`, `saveScores`, `ranking`, `ties`, `tournaments`). |
| `export.php` | Classement en PDF ou CSV. |
| `lib/resultanseo.php` | Lecture et écriture dans les tables Ianseo. |
| `assets/resultanseo.js`, `assets/resultanseo.css` | Interface. |
| `tools/package.sh` | Construit `resultanseo-<version>.zip` pour le store. |
| `tests/check.sh` | Contrôle de syntaxe PHP et JS. |
