# Apparence (module Ianseo)

Change les couleurs d'Ianseo : un mode sombre, des préréglages, ou vos propres couleurs.

Installation : depuis Compet+ Store, ou en déposant le dossier `apparence/` dans `Modules/Custom/`.
Menu **Modules ▸ Apparence**.

## Choix proposés

| Préréglage | Style |
|---|---|
| Ianseo classique | Les couleurs d'origine (le module ne change rien). |
| Sombre | Fond anthracite, texte clair, accents bleus. |
| Nuit | Sombre bleu nuit, accents dorés. |
| Océan | Bleu-vert. |
| Forêt | Vert. |
| Terracotta | Tons chauds, sable et brique. |
| Lavande | Violet doux. |
| Personnalisé | Six couleurs au choix (sélecteur ou code `#rrggbb`), en partant d'un préréglage. |

**Personnalisé.** Les six couleurs sont : fond de page, tableaux et champs, texte, couleur
principale (bandeaux, liens, menu), texte sur la couleur principale, en-têtes de tableau. Les
autres teintes (bordures, survol, lignes alternées, champs désactivés) en sont déduites.
- Un contraste trop faible est signalé (critères WCAG : 4,5:1 pour le texte, 3:1 pour les
  titres et liens).
- Un fond sombre passe automatiquement les couleurs d'état d'Ianseo (vert, jaune, rouge…) en
  teintes foncées, ainsi que les listes déroulantes et cases du navigateur.

**Aperçu.** Un clic sur un préréglage ou un changement de couleur s'applique tout de suite à la page.
On enregistre ensuite :
- **Appliquer à ce poste** : retenu par ce navigateur (cookie, 400 jours) ;
- **Appliquer à toute l'installation** : vaut pour tous les postes qui n'ont pas fait leur propre
  choix. Demande le droit Ianseo « Root » (accordé d'office en local) ;
- **Ce poste suit l'installation** : oublie le choix du poste.

Les impressions PDF d'Ianseo ne changent pas.

## Comment ça marche

- **Couleurs d'Ianseo.** Ianseo dessine presque tout avec les variables CSS de
  `Common/Styles/colors.css` (`--header-dark`, `--table-background`, `--text-white`…). Le thème
  redéfinit ces variables. Il remplace aussi les quelques couleurs écrites en dur dans
  `Blue_screen.css` et `Menu.css` : barre de menus, sous-menus, champs désactivés, alertes, ligne
  survolée.
- **Injection sur chaque page.** Ianseo inclut le `menu.php` de chaque module pendant qu'il affiche
  sa barre de menus. Celui du module y écrit un bloc `<style id="ianseo-apparence">`, placé après
  les feuilles d'Ianseo, donc prioritaire. Pas de fichier à charger, pas de clignotement.
  - Rien n'est écrit pour « Ianseo classique ».
  - Une erreur du module ne casse jamais une page.
- **Réglages.**
  - Installation : `ModulesParameters`, module `Apparence`, paramètre `theme`, compétition 0
    (JSON, par exemple `{"preset":"dark"}`).
  - Poste : cookie `ianseo_apparence`, même format.
  - Les deux sont vérifiés (préréglage connu, couleurs `#rrggbb`) avant d'être utilisés.

## Les modules Compet+ suivent le thème

Quand un thème est actif, Apparence publie aussi un jeu de variables communes, pour les modules :

| Variable | Rôle |
|---|---|
| `--app-bg`, `--app-surface`, `--app-soft` | fond de page, cartes, zones discrètes |
| `--app-text`, `--app-muted`, `--app-line` | texte, texte secondaire, bordures |
| `--app-primary`, `--app-primary-2`, `--app-primary-soft`, `--app-primary-line`, `--app-on-primary`, `--app-header` | couleur principale et ses déclinaisons, texte posé dessus, en-têtes |
| `--app-ok`, `--app-warn`, `--app-bad` (+ `-bg`, `-line`) | états : réglé, attention, erreur |
| `--app-shadow`, `--app-dark` | ombre ; 1 sur un thème sombre |
| `--app-plate`, `--app-plate-pad` | plaque sombre derrière un logo prévu pour fond sombre (thème clair seulement) |

Chaque module écrit ses couleurs sous la forme `var(--app-surface, #fff)`. Sans thème, ou en « Ianseo
classique », ces variables n'existent pas : chaque module garde exactement son apparence. Modules
adaptés : Greffe, Result'Anseo, Rapport d'arbitrage, Tirage au sort, Records, Contrôle des feuilles,
eArchery (hors scène du jeu), Compet+ Store, Formation Ianseo.

Un nouveau module n'a qu'à faire de même pour suivre le thème.

## Limites

- Les pages qui fixent leurs couleurs elles-mêmes (styles écrits dans la page, certains écrans
  d'Ianseo, modules d'autres auteurs) gardent leurs couleurs. Les dessins (scène d'eArchery,
  vignettes et bandeau du Compet+ Store) aussi.
- Les images d'Ianseo (logos, flèches du menu) ne changent pas ; en mode sombre, le logo du
  bandeau est éclairci.

## Fichiers

| Fichier | Rôle |
|---|---|
| `lib/theme.php` | Préréglages, couleurs déduites, CSS du thème, réglages. |
| `menu.php` | Écrit le thème sur chaque page ; entrée Modules ▸ Apparence. |
| `index.php`, `assets/` | Écran de choix avec aperçu. |
| `api.php` | `state`, `css` (aperçu et contrastes), `save` (poste ou installation), `reset`. |
| `tests/check.sh` | Syntaxe, lisibilité de chaque préréglage, CSS généré. |
| `tools/package.sh` | Construit `apparence-<version>.zip` pour le store. |
