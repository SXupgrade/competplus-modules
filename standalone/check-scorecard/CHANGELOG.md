# Changelog — check-scorecard (module autonome)

## 0.4.0

- **Vérification par distance.** Après le choix du départ, la barre « Que vérifier ? » propose
  « Feuille complète » ou « Distance 1 · 18m », « Distance 2 »…
  - En mode distance, la liste, l'avancement, les filtres et le bouton « Valider » ne portent que
    sur cette distance.
  - Le détail n'affiche que les flèches de cette distance.
- Le mode « Feuille complète » (validation de toute la feuille en un clic) est inchangé.
- Quand toutes les distances d'une feuille sont validées, le total l'est automatiquement, et la
  feuille passe « Vérifiée » ; retirer une distance retire aussi la validation du total.
- Le dernier départ et le dernier mode choisis sont mémorisés sur le poste.

## 0.3.0

- Module autonome pour le Compet+ Store (`Modules/Custom/check-scorecard/`), sorti de
  `competplus-modules/modules/check-scorecard` (0.2.0).
- Nouvelle interface simple, sans vocabulaire technique :
  - départs, recherche et filtres ;
  - barre d'avancement ;
  - « Valider la feuille » en un clic ;
  - détail des flèches par volée et validation distance par distance.
- Nouvelle action « valider toute la feuille » : total et toutes les distances en une fois.
- Noms de distances affichés (ex. « 18m ») quand toutes les catégories partagent le même.
- Actualisation automatique toutes les minutes.
