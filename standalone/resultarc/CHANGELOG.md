# Changelog — Result'Arc

## 0.2.0

- **Entrée Result'Arc dans la barre de menus d'Ianseo**, à la place de Modules ▸ Result'Arc :
  Accueil, puis les sous-menus Pré-compétition, Compétition, Post-compétition et Outils, avec les
  écrans du module. Chaque écran a sa propre adresse (`index.php?v=<écran>`), gardée à jour quand on
  navigue dans le module (un rechargement reste sur le même écran).
- **« Ouvrir » une compétition reste dans Result'Arc.** Avant, l'ouverture menait à l'accueil
  d'Ianseo. Elle passe toujours par `Common/TourOn.php` d'Ianseo (droits, mise à jour avant
  ouverture), avec un retour dans le module : Accueil si aucune compétition n'était ouverte,
  Concours si l'on change de compétition.

## 0.1.0

Première version : l'ergonomie de l'ancien logiciel Result'Arc, branchée sur Ianseo.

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
