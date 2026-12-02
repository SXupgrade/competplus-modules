# Changelog — Rapport d'arbitrage

## 0.1.1

- **Suit le module Apparence.** Les couleurs du module lisent les variables `--app-…` publiées par
  Apparence quand un thème est actif (mode sombre, préréglages, couleurs personnalisées) ; sans
  thème, ou sans le module, rien ne change. Les variables du module sont déclarées sur `:root` pour
  que ses fenêtres et messages, ajoutés en bas de page, les voient aussi.

## 0.1.0

Première version.

- Le rapport d'arbitre de la FFTA (annexe 2, version novembre 2026) dans Ianseo. Trois formulaires,
  choisis selon la compétition : Extérieur et 18 m, Campagne / Nature / 3D, Run-Archery.
- Questions dans `FinalReportQ` (identifiants `F…`), réponses dans `FinalReportA` : les tables du
  rapport final d'Ianseo, dont les questions d'origine ne sont pas modifiées.
- Menu Compétition ▸ Rapport d'arbitrage FFTA, juste après « Rapport final ». Droit et verrou du
  rapport final d'Ianseo.
- Écran avec enregistrement automatique, valeurs reprises d'Ianseo (dates, club, staff, jury,
  cibles, départs, participants, blasons), points à contrôler en ✓ / ✗ / N/A.
- PDF au format du formulaire FFTA, rempli ou vierge.
