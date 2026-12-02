# Changelog — earchery (module autonome)

## 0.2.1

- **Suit le module Apparence.** Les couleurs du module lisent les variables `--app-…` publiées par
  Apparence quand un thème est actif (mode sombre, préréglages, couleurs personnalisées) ; sans
  thème, ou sans le module, rien ne change. Les variables du module sont déclarées sur `:root` pour
  que ses fenêtres et messages, ajoutés en bas de page, les voient aussi.
  La scène du jeu (ciel, herbe, cible) garde ses couleurs : c'est un dessin.

## 0.2.0

- Le prototype devient un vrai petit jeu, module autonome du Compet+ Store
  (`Modules/Custom/earchery/`), sans le socle `competplus-modules`.
- Trois niveaux : Débutant 18 m, Confirmé 30 m avec vent, Expert 50 m avec vent changeant.
- Tir réaliste et simple :
  - bander en appuyant, relâcher pour tirer ;
  - viseur qui bouge avec la respiration et tremble si l'on tient trop longtemps ;
  - flèche qui tombe si l'arc n'est pas assez bandé, et vent à compenser.
- 4 volées de 3 flèches : score, 10 et X, médailles, récapitulatif des volées.
- Classement par niveau (20 meilleurs), partagé dans Ianseo.
- Souris, tactile et clavier ; son désactivable ; cadrage adapté au téléphone.
