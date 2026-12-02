# Changelog — Apparence

## 0.2.0

- **Les modules Compet+ suivent le thème.** Quand un thème est actif, Apparence publie aussi des
  variables communes `--app-…` (fond, surfaces, texte, couleur principale, en-têtes, états ok /
  attention / erreur et leurs bordures, ombre). Greffe, Result'Anseo, Rapport d'arbitrage, Tirage au
  sort, Records, Contrôle des feuilles, eArchery, Compet+ Store et Formation Ianseo les lisent.
  Sans thème, ou en « Ianseo classique », aucune n'est publiée : chaque module garde son apparence.
- `--app-plate` : plaque sombre derrière un logo dessiné pour fond sombre (Compet+ Store), sur un
  thème clair seulement.

## 0.1.0

Première version.
- Couleurs d'Ianseo réglables : Ianseo classique, Sombre, Nuit, Océan, Forêt, Terracotta, Lavande, ou
  six couleurs personnalisées, avec les autres teintes déduites et une alerte de contraste.
- Aperçu immédiat. Choix pour ce poste (cookie) ou pour toute l'installation (droit « Root »).
- Thème appliqué à toutes les pages d'Ianseo par le `menu.php` du module : variables de
  `colors.css` redéfinies, couleurs écrites en dur corrigées (menus, champs désactivés, alertes).
