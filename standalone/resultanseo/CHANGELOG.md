# Changelog — Result'Anseo

## 0.5.1

- **Suit le module Apparence.** Les couleurs du module lisent les variables `--app-…` publiées par
  Apparence quand un thème est actif (mode sombre, préréglages, couleurs personnalisées) ; sans
  thème, ou sans le module, rien ne change. Les variables du module sont déclarées sur `:root` pour
  que ses fenêtres et messages, ajoutés en bas de page, les voient aussi.

## 0.5.0

- **Édition classement : tirs hors épreuve en fin de listing**, par défaut (case « avec les tirs
  hors épreuve »). Ce sont les archers dont la participation aux épreuves individuelles est à « non »
  dans Ianseo (`EnIndFEvent = 0`) : ils sont classés entre eux, après toutes les épreuves, sous le
  nom de l'épreuve de leur arme et de leur classe, avec la mention « hors épreuve ». Le PDF l'écrit
  dans le titre de la section, le CSV dans une colonne « Hors épreuve ».
- Les tireurs à égalité restent par épreuve, sans les tirs hors épreuve.

## 0.4.0

- **Édition classement par épreuve**, et non plus par arme × classe. Les épreuves sont celles
  d'Ianseo (`Events`, archers dans `Individuals`) : une épreuve qui réunit plusieurs classes
  (« U13-U15 Femme Arc à Poulies ») forme un seul classement, dans l'ordre des épreuves d'Ianseo.
  Le filtre « Catégories » devient « Épreuves ». Une colonne Cat. donne la catégorie de chaque
  archer, à l'écran, en PDF et en CSV.
- Classement général d'une épreuve entière : rang d'Ianseo (`IndRank`, avec ses départages).
  Avec un filtre (région, département, départs) : rangs recalculés dans la sélection, comme avant.
- Les engagements hors de toute épreuve sont signalés sous le classement.
- **Tireurs à égalité** : regroupés par épreuve, eux aussi.
- Liens : « Classement Ianseo » ouvre le classement par épreuve d'Ianseo
  (`Qualification/PrnIndividualAbs.php`) ; Listes propose les deux classements d'Ianseo.

## 0.3.0

- **Nouveau nom : Result'Anseo**, identifiant `resultanseo` (dossier `Modules/Custom/resultanseo/`,
  entrée de menu « Result'Anseo »). Les versions 0.1.0 et 0.2.0 s'appelaient `resultarc`.
  Rien d'autre ne change, et aucune donnée n'est à reprendre : le module écrit tout dans Ianseo.
- Une installation de test sous l'ancien nom est à retirer : supprimer le dossier
  `Modules/Custom/resultarc/` (ou le désinstaller depuis Compet+ Store s'il y a été installé),
  sinon les deux entrées de menu apparaissent.

## 0.2.0

- **Entrée Result'Anseo dans la barre de menus d'Ianseo**, à la place de Modules ▸ Result'Anseo :
  Accueil, puis les sous-menus Pré-compétition, Compétition, Post-compétition et Outils, avec les
  écrans du module. Chaque écran a sa propre adresse (`index.php?v=<écran>`), gardée à jour quand on
  navigue dans le module (un rechargement reste sur le même écran).
- **« Ouvrir » une compétition reste dans Result'Anseo.** Avant, l'ouverture menait à l'accueil
  d'Ianseo. Elle passe toujours par `Common/TourOn.php` d'Ianseo (droits, mise à jour avant
  ouverture), avec un retour dans le module : Accueil si aucune compétition n'était ouverte,
  Concours si l'on change de compétition.

## 0.1.0

Première version (sous le nom provisoire « resultarc ») : l'ergonomie des anciens logiciels de résultats des clubs, branchée sur Ianseo.

- Coquille : menu en accordéon (Pré-compétition, Compétition, Post-compétition, Outils), tuiles,
  raccourcis F4 / F5 / F6 / F10, double-clic sur une ligne, menu replié sur téléphone.
- Concours : fiche de la compétition et des départs ; liste des compétitions à ouvrir ; création par
  le formulaire d'Ianseo.
- Jury – Arbitres – Entraîneurs, dans `TournamentInvolved`.
- Engagements : tableau, fiche avec recherche dans la base des licences d'Ianseo, enregistrement par
  `saveField()` d'Ianseo ; tarif et paiement lus dans la Greffe quand elle est installée.
- Génération des cibles (réaffectation ou génération complète) et affectation à la main (arbre et
  grille, échange de places).
- Saisie des résultats au clavier, cible par cible (score, 10 et 9 par distance), avec le recalcul
  des classements d'Ianseo.
- Tireurs à égalité.
- Édition du classement : général, régional ou départemental, départs, N premiers, catégories ; à
  l'écran, en PDF et en CSV.
- Liens vers les impressions et écrans d'Ianseo, et vers la Greffe.
