# Changelog — toss (module autonome)

## 0.3.1

- **Suit le module Apparence.** Les couleurs du module lisent les variables `--app-…` publiées par
  Apparence quand un thème est actif (mode sombre, préréglages, couleurs personnalisées) ; sans
  thème, ou sans le module, rien ne change. Les variables du module sont déclarées sur `:root` pour
  que ses fenêtres et messages, ajoutés en bas de page, les voient aussi.

## 0.3.0

- Nouvelle interface, simple et sans jargon :
  - deux grandes tuiles « Pile ou face » / « Dans une liste », et un seul bouton « Tirer au sort » ;
  - une animation : pièce qui tourne, ou noms qui défilent puis ralentissent ;
  - un grand résultat ;
  - « Derniers tirages » à côté.
- Vocabulaire simplifié : « justificatif » au lieu de « preuve », « code de garantie » au lieu
  d'« engagement ». Aucun terme technique hors du volet « Détails techniques ».
- Option « Afficher un code de garantie avant de révéler », conseillée devant témoins : le tirage
  est scellé, le code (ex. `CC4D-3F84`) est annoncé, puis le résultat est révélé.
- Vérification toujours accessible :
  - un clic sur un tirage de l'historique, puis « Vérifier ce tirage » ;
  - « Vous avez reçu un justificatif ? Vérifiez-le » accepte un fichier ou un texte collé ;
  - « Pourquoi c'est équitable » explique le principe en trois points.
- Algorithme, format des justificatifs et stockage inchangés : les tirages de la 0.2.0 restent
  vérifiables.

## 0.2.0

- Premier module autonome pour le Compet+ Store, sorti de `competplus-modules/modules/toss`
  (0.1.0). Il s'installe tel quel dans `Modules/Custom/toss/` et n'utilise aucun code commun.
- Historique des tirages conservé dans Ianseo (`ModulesParameters`, par compétition) au lieu du
  navigateur.
- Le serveur revérifie chaque preuve avant de l'enregistrer, et vérifie les preuves collées.
- Même algorithme et même format de preuve que la 0.1.0.
