# Équipes (module Ianseo)

Crée et compose les **épreuves par équipe que l'organisateur configure lui-même** (équipes de club,
de comité, de sélection, mixtes…), montre les équipes telles qu'Ianseo les forme, et imprime leur
liste et leur classement. Les équipes automatiques par classe × arme qu'Ianseo fait sans
configuration (« Tir par Équipe ») sont volontairement laissées de côté.

Installation : depuis Compet+ Store, ou en déposant le dossier `equipes/` dans `Modules/Custom/`.
Menus : **Modules ▸ Équipes**, **Participants ▸ Équipes (module)**, et dans **Impressions** :
« Liste des équipes (module) » et « Classement des équipes (module) ».

Droits, comme les écrans d'Ianseo :
- **Participants** (pEntries) : lecture pour voir, écriture pour composer les équipes et corriger
  les autres tirs ;
- **Compétition** (cData) en écriture pour créer ou supprimer une épreuve et pour désactiver.

Les verrous d'Ianseo sont respectés (participants, données de la compétition), et une épreuve dont
les matchs ont déjà un score n'est plus modifiable.

## Onglet Épreuves — activer, désactiver

- **Activer** ou **Ajouter une épreuve équipe** ouvre un assistant en 6 étapes :
  1. code (2 à 10 lettres ou chiffres) et nom ;
  2. mixte ou non ;
  3. nombre de scores comptés (pair pour une épreuve mixte : moitié femmes, moitié hommes) ;
  4. profils admis (arme × classe), par case ou par ligne entière ;
  5. champ de la fiche archer qui forme les équipes : **Club** (champ 1), **Clubs / Pays (2)** ou
     **Clubs / Pays (3)** ;
  6. vérification puis création.
- Dans Ianseo, l'assistant crée l'épreuve par équipe (comme « Gestion des Épreuves », sans phases
  finales : elles se règlent ensuite dans Ianseo si besoin), ses règles de composition et le mode de
  création « Toujours 1ère / 2ème / 3ème équipe ». Une épreuve mixte a deux groupes de règles, les
  classes femmes puis les classes hommes, chacun avec la moitié des scores ; une classe ni femme ni
  homme ne peut pas y entrer.
- **Désactiver** affiche d'abord combien d'archers ont chacune des trois cases (« Tir par Équipe »,
  « Épreuve par Équipe », « Épreuve Équipe Mixte »), puis les passe toutes à Non. Les épreuves par
  équipe sont supprimées avec leurs équipes si la case est cochée (cochée par défaut). Refusé si un
  match par équipe a déjà un score.

## Onglet Équipes — voir et composer

Pour l'épreuve choisie :
- à gauche, les archers des profils admis qui ne sont dans aucune équipe ;
- à droite, les équipes **telles qu'Ianseo les forme** : mêmes règles que son calcul (case de
  l'épreuve à Oui, profil admis, statut qui tire, champ d'équipe renseigné), tous les archers de
  l'équipe, les meilleurs scores comptés et les autres marqués d'une *, le total, et « incomplète »
  quand il manque des archers (Ianseo ne la classe pas).

Composer :
- **Glisser** un archer sur une équipe (ou le sélectionner, clic ou Entrée, puis « Ajouter ici »).
  Sa case « Épreuve par Équipe » (ou « Épreuve Équipe Mixte ») passe à Oui et, en champ 2 ou 3,
  son champ prend le code de l'équipe.
- **×** retire l'archer : la case repasse à Non et, en champ 2 ou 3, son champ est vidé. Si la même
  case le fait aussi entrer dans une autre épreuve, le module le dit avant.
- En champ 2 ou 3, **Créer l'équipe** ajoute un code et un nom (une nouvelle ligne de Clubs/Pays) ;
  l'équipe reste affichée vide jusqu'à ce qu'on y glisse des archers.
- En champ 1, on ne crée pas d'équipe : un archer n'entre que dans l'équipe de son club. Deux
  équipes d'un même club passent par le champ 2.
- Un autre tir ne peut pas entrer dans une équipe.
- Plus d'archers que de scores comptés : aucune limite, Ianseo compte les meilleurs.

Après chaque changement, le module fait recalculer les équipes par Ianseo (son propre calcul).

## Onglet Autres tirs

Même règle que la Vérification des Participants FFTA : pour une même licence dans une même arme ×
classe, seul le départ le plus bas compte ; les départs suivants sont des autres tirs (une même
licence dans une autre arme est un premier tir). Le bouton retire les trois cases équipe à tous les
autres tirs qui en ont une. La règle s'applique aussi hors FFTA.

## Impressions

PDF dans la mise en page d'Ianseo (en-tête de la compétition, logos, pied de page), pour une épreuve
ou toutes :
- **Liste des équipes** : chaque équipe avec tous ses archers (licence, arme × classe, club, départ) ;
- **Classement des équipes** : rang, total, 10 et 9, et le score de chaque archer, avec une * sur
  ceux qui ne comptent pas dans le total.

## Données

Aucune table : le module écrit dans les tables d'Ianseo (`Events`, `EventClass`, `Countries`,
`Entries`) puis appelle son calcul des équipes. Seule la liste des équipes créées ici (pour les
afficher vides) est gardée dans `ModulesParameters` (« Equipes », `teams.<épreuve>`).

## Tests

`tests/check.sh` : syntaxe, et les règles sans base de données (autres tirs, champ d'équipe selon
le mode, membres et scores comptés comme Ianseo, classement, groupes d'une épreuve mixte).
`tools/package.sh [dossier]` construit `equipes-<version>.zip`.
