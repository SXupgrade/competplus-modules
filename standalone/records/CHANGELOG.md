# Changelog — records (module autonome)

## 0.4.1

- **Suit le module Apparence.** Les couleurs du module lisent les variables `--app-…` publiées par
  Apparence quand un thème est actif (mode sombre, préréglages, couleurs personnalisées) ; sans
  thème, ou sans le module, rien ne change. Les variables du module sont déclarées sur `:root` pour
  que ses fenêtres et messages, ajoutés en bas de page, les voient aussi.

## 0.4.0

- Module autonome pour le Compet+ Store (`Modules/Custom/records/`), sorti de
  `competplus-modules/modules/records` (0.3.0). Le catalogue existant est repris tel quel, dans
  les tables de Ianseo.
- Nouvelle interface simple, sans vocabulaire technique, en deux onglets :
  - **Ce concours** : listes suivies, records battus en cartes « trophée », mise à jour des
    listes ;
  - **Mes listes de records** : cartes par liste, tableau avec recherche, ajout, modification et
    suppression d'un record, import avec aperçu, téléchargement en CSV.
- Ajouté : suppression d'un record seul.
- Ajouté : records battus affichés avec le nouveau score.
- Corrigé : un import ou un enregistrement ne renomme plus une liste existante (elle prenait son
  code comme nom).
