# Rapport d'arbitrage (module Ianseo)

Le rapport d'arbitre de la FFTA (Règlements sportifs et arbitrage, annexe 2, version novembre 2026),
rempli dans Ianseo et imprimé au format du formulaire fédéral.

Installation : depuis Compet+ Store, ou en déposant le dossier `rapport-arbitrage/` dans
`Modules/Custom/`.

**Menu.** Compétition ▸ **Rapport d'arbitrage FFTA**, juste après le sous-menu « Rapport final »
d'Ianseo, au même niveau :
- Remplir le rapport d'arbitrage (« Voir » en lecture seule) ;
- Imprimer le rapport d'arbitrage ;
- Imprimer le formulaire vierge.

Le droit est celui du rapport final d'Ianseo : Compétition › Rapport final (`cFinalReport`), en
écriture pour remplir. Le verrou « Rapport final » d'Ianseo (Compétition › Sécurité) passe le
rapport en lecture seule.

## Trois formulaires, choisis selon la compétition

| Compétition dans Ianseo | Formulaire FFTA |
|---|---|
| Extérieur, salle (18 m), beursault | Tir à l'arc Extérieur et Tir à 18m (pages 100–101) |
| Campagne, nature, 3D | Tir en campagne, Parcours Nature et Tir sur Cibles 3D (pages 102–103) |
| Run Archery (type 48) | Run-Archery (pages 104–105) |

Les trois reprennent les mêmes blocs : en-tête du concours, jury d'appel, points à contrôler
(conforme, non conforme, sans objet), records et horaires, antenne médicale, observations,
résultats et signature. Chacun a en plus ses blocs à lui :
- Extérieur et 18 m : mesures du terrain, horaires par départ, éclairage ;
- Campagne, nature et 3D : format de l'épreuve ;
- Run Archery : épreuves et officiels.

## À l'écran

- Enregistrement automatique, champ par champ, quelques instants après chaque modification. L'état
  s'affiche en haut (« Enregistré à 15:49 »).
- **Repris d'Ianseo** (étiquette « Ianseo ») : un champ jamais rempli propose ce qu'Ianseo sait
  déjà. Ces valeurs sont enregistrées avec la première modification du rapport.
  - Dates du concours, lieu.
  - Club organisateur et son code (n° d'agrément). Le département et le comité régional sont
    déduits du code club (2 chiffres de région, puis 2 de département).
  - Type de concours, nombre de cibles, de départs et de participants, blasons utilisés.
  - Arbitre responsable, adjoints, stagiaires et jury d'appel, d'après le staff de la compétition
    (Compétition › Staff de la compétition, ou l'écran Jury de Result'Anseo).
- Points à contrôler : ✓ / ✗ / N/A par ligne, un second clic efface ; « Reste conforme » marque
  conformes les points sans réponse d'un bloc. Les points non conformes sont comptés en haut, pour
  penser à les détailler dans « Observations ».

## PDF

Mise en page du formulaire FFTA, dans le style des impressions d'Ianseo : cases cochées, tableau des
points à contrôler sur deux colonnes, horaires par départ, observations. Un champ jamais rempli
y reçoit la valeur d'Ianseo. « Formulaire vierge » imprime le même document sans aucune réponse,
pour le remplir à la main.

## Données : les tables du rapport final d'Ianseo

| Table | Contenu |
|---|---|
| `FinalReportQ` | Les questions, communes à toutes les compétitions. Le module ajoute les siennes, identifiants `F…` (`FA` en-tête, `FA01` question…), `FrqTip = 'FFTA'`. Les questions d'Ianseo (fédération italienne, identifiants `A`–`Z`, `a01`…) ne sont pas modifiées. |
| `FinalReportA` | Les réponses : une ligne par question et par compétition, écrites comme le fait l'écran Rapport final d'Ianseo (oui/non = `1`/`0`, plusieurs choix séparés par `|`, dates `AAAA-MM-JJ`). |

- `FrqStatus` suit la convention d'Ianseo, un masque sur `Tournament.ToCategory` : 1 extérieur,
  2 salle, 4 campagne, 8 3D, 16 beursault. Le module y ajoute 32 pour le Run Archery.
- Conséquence : l'écran Rapport final d'Ianseo, son impression et son export affichent aussi les
  questions FFTA, avec leurs réponses, à côté des questions italiennes.
- La sauvegarde d'une compétition (Exporter) emporte les réponses.
- Les questions sont installées à la première ouverture et à chaque mise à jour du module
  (`upgrade.php`), puis seulement quand le formulaire change. Un repère est gardé dans
  `ModulesParameters` (`RapportArbitrage` / `schema`, compétition 0).
- Une question retirée d'une version suivante disparaît de `FinalReportQ`. Ses réponses restent
  dans `FinalReportA`.

## Fichiers

| Fichier | Rôle |
|---|---|
| `lib/schema.php` | Le formulaire FFTA : sections, questions, choix, formulaires concernés. Seule source, utilisée pour `FinalReportQ`, l'écran et le PDF. |
| `lib/rapport.php` | Installation des questions, valeurs reprises d'Ianseo, lecture et enregistrement des réponses. |
| `index.php`, `assets/` | Écran. |
| `api.php` | `state` (lecture), `save` (réponses en JSON base64url, jeton de session). |
| `export.php` | PDF rempli ou vierge (`?blank=1`). |
| `menu.php` | Entrée placée après « Rapport final » dans le menu Compétition. |
| `upgrade.php` | Appelé par Compet+ Store après installation ou mise à jour. |
| `tests/check.sh` | Syntaxe PHP et JS, cohérence du formulaire (identifiants, sections, choix). |
| `tools/package.sh` | Construit `rapport-arbitrage-<version>.zip` pour le store. |
