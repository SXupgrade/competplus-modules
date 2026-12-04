# Changelog

## Non publié - Matchs de classement, module autonome

- Ajout de `standalone/matchs-classement/` (0.1.0) : un clic crée dans Ianseo toutes les épreuves
  de classement d'un tableau (5–8, 9–16, 13–16…), en partant de l'épreuve mère. Voir
  `standalone/matchs-classement/README.md`.

## Non publié - Planif finales 0.1.3

- `standalone/planif-finales/` 0.1.3 : les épreuves de classement des perdants sont listées à tous
  les niveaux (perdants des perdants…), avec les places attribuées.

## Non publié - Smart planning et Smart FOP, modules autonomes

- Ajout de `standalone/smart-planning/` (0.1.0) : le programme de la compétition tel qu'il sera
  imprimé, modifiable sur place (titre / sous-titre / texte étiquetés, horaire, durée, retard),
  et son PDF moderne. Voir `standalone/smart-planning/README.md`.
- Ajout de `standalone/smart-fop/` (0.1.0) : l'aménagement du terrain tel qu'il sera imprimé,
  zones modifiables sur le plan (poignées, distance, catégories, blason), entraînements placés
  sur le terrain, et son PDF moderne. Voir `standalone/smart-fop/README.md`.

## Non publié - Score finales 0.1.1

- `standalone/score-finales/` 0.1.1 : saisie du résultat final seul (points de set ou total),
  au choix pour toute la page ou match par match, barrage compris.

## Non publié - Planif finales 0.1.1 et 0.1.2

- `standalone/planif-finales/` 0.1.1 : journées dans la frise (en-tête par jour, + Jour, date
  d'une journée ou d'un créneau modifiable, glisser un bloc d'un jour à l'autre) ; jours hors des
  dates de la compétition acceptés et signalés.
- `standalone/planif-finales/` 0.1.2 : propagation des horaires (« Décaler la suite » après un
  changement d'heure ou de durée, « Enchaîner le jour »), selon la durée de chaque créneau.

## Non publié - Licence Apache 2.0

- Le dépôt passe sous licence Apache 2.0 (`LICENSE`, `NOTICE`, champ `license` de
  `package.json`), à la place de la licence « à définir ».
- Les zips des modules autonomes embarquent `LICENSE` et `NOTICE`.

## Non publié - Score finales, module autonome

- Ajout de `standalone/score-finales/` (0.1.0) : saisie des phases finales en vue terrain (un
  créneau à la fois, matchs à leurs cibles), menus Modules et Phases finales.
  - Volée par volée, points de set, barrage et abandon ; vainqueur et passage au tour suivant
    décidés par le moteur d'Ianseo, comme sa saisie en tableau.
  - Voir `standalone/score-finales/README.md`.

## Non publié - Planif finales, module autonome

- Ajout de `standalone/planif-finales/` (0.1.0) : planification des phases finales en vue terrain
  (créneaux × cibles), menus Modules et Phases finales.
  - Phases des épreuves et sous-épreuves posées en blocs par glisser-déposer ; un ou deux archers
    par cible, cible vide entre les duels ; byes sans cible.
  - Heures et cibles écrites dans Ianseo comme ses pages de programmation.
  - Voir `standalone/planif-finales/README.md`.

## Non publié - RGPD, module autonome ; Synchro Compet+ 0.1.1

- Ajout de `standalone/rgpd/` (0.1.0) : marque les archers qui refusent la publication de leurs
  informations et imprime les listes et résultats d'Ianseo avec eux anonymisés, menus Modules,
  Participants et Impressions.
  - Même enregistrement que Compet+ (`CompetPlusPrivacy` / `gdpr.optout.<EnId>`).
  - Onze PDF natifs d'Ianseo (listes, classements, équipes, médaillés) : « Archer #numéro », sans
    prénom, licence ni date de naissance ; club, scores et place conservés.
  - Voir `standalone/rgpd/README.md`.
- `standalone/competplus-sync/` 0.1.1 : refus de publication écrit sous la clé de Compet+ et lu
  sous les deux formes pour la publication des résultats (un refus saisi dans Compet+ n'était pas
  vu).

## Non publié - Archers étrangers, module autonome

- Ajout de `standalone/archers-etrangers/` (0.1.0) : range les archers sans licence FFTA dans la
  table de consultation de leur pays (LUX, BEL…), avec leur vraie licence ou un numéro unique,
  menus Modules et Participants ▸ Archers étrangers.
  - Ianseo remplit leur fiche depuis cette table ; l'export FFTA écrit 999999 pour eux et les
    garde tous (un 999999 commun n'en gardait qu'un par départ).
  - Conversion en un clic des archers d'une compétition en 999999 ou sans table.
  - Archers remis si la mise à jour des tables d'Ianseo les efface.
  - Voir `standalone/archers-etrangers/README.md`.

## Non publié - Équipes, module autonome

- Ajout de `standalone/equipes/` (0.1.0) : épreuves par équipe configurées par l'organisateur
  (club, club 2, club 3, mixtes), menus Modules ▸ Équipes, Participants et Impressions.
  - Assistant de création de l'épreuve dans Ianseo ; désactivation avec décompte des cases équipe.
  - Équipes telles qu'Ianseo les forme, composition par glisser-déposer, scores non comptés marqués *.
  - Autres tirs : leurs cases équipe retirées d'un bouton ; PDF liste et classement des équipes.
  - Voir `standalone/equipes/README.md`.

## Non publié - Placement des poules, module autonome

- Ajout de `standalone/rr-placement/` (0.1.0) : place le premier niveau d'un round robin selon un
  ordre choisi (classement de l'an dernier, liste collée d'un tableur) au lieu des qualifications,
  menu Modules ▸ Placement des poules.
  - La tête de série n prend la place du n-ième des qualifications : poules, rencontres et cibles
    d'Ianseo inchangées ; écriture identique à celle d'Ianseo (participants, rencontres, exempts).
  - Figé dès qu'une rencontre du niveau a commencé ; réaffectation par Ianseo signalée et
    réparable ; équipes non formées signalées.
  - Voir `standalone/rr-placement/README.md`.

## Non publié - Synchro Compet+, module autonome

- Ajout de `standalone/competplus-sync/` (0.1.0) : relie une compétition Ianseo à
  inscriptions.competplus.fr et resultats.competplus.fr, menu Modules ▸ Synchro Compet+.
  - Jetons vérifiés puis partagés avec Compet+.
  - Import des inscrits avec aperçu (Ianseo fait foi : changements à valider, annulations
    signalées, rien supprimé), cibles et paiements renvoyés à inscriptions, résultats des
    qualifications publiés.
  - Envois automatiques par tâche planifiée (`sync.php`) ou page ouverte.
  - Onglet Quiver+ (Compet+ requis).
  - Voir `standalone/competplus-sync/README.md`.

## Non publié - Les modules suivent le thème d'Apparence

- Apparence 0.2.0 publie, quand un thème est actif, des variables communes `--app-…` (surfaces,
  texte, couleur principale, états). Greffe 0.4.2, Result'Anseo 0.5.1, Rapport d'arbitrage 0.1.1,
  Tirage au sort 0.3.1, Records 0.4.1, Contrôle des feuilles 0.4.1 et eArchery 0.2.1 les lisent, avec
  leurs couleurs d'origine en secours : sans thème, rien ne change. (Compet+ Store 1.1.5, dépôt
  competplus, et Formation Ianseo, dépôt Formations-ianseo, font de même.)

## Non publié - Apparence, module autonome

- Ajout de `standalone/apparence/` (0.1.0) : les couleurs d'Ianseo, menu Modules ▸ Apparence.
  Mode sombre, préréglages (Nuit, Océan, Forêt, Terracotta, Lavande), couleurs personnalisées
  avec alerte de contraste, aperçu immédiat ; pour ce poste ou pour toute l'installation.
  Voir `standalone/apparence/README.md`.

## Non publié - Rapport d'arbitrage, module autonome

- Ajout de `standalone/rapport-arbitrage/` (0.1.0) : le rapport d'arbitre de la FFTA (annexe 2 des
  Règlements sportifs et arbitrage) dans Ianseo, menu Compétition ▸ **Rapport d'arbitrage FFTA**,
  juste après « Rapport final ».
  - Trois formulaires selon la compétition : Extérieur et 18 m, Campagne / Nature / 3D,
    Run-Archery.
  - Questions ajoutées à `FinalReportQ` (identifiants `F…`, celles d'Ianseo inchangées), réponses
    dans `FinalReportA`, comme le rapport final d'Ianseo. Droit et verrou du rapport final.
  - Enregistrement automatique, valeurs reprises d'Ianseo, PDF au format FFTA (rempli ou vierge).
  - Voir `standalone/rapport-arbitrage/README.md`.

## Non publié - Result'Anseo, module autonome

- Ajout de `standalone/resultanseo/` (0.5.0) : l'ergonomie des anciens logiciels de résultats des clubs,
  branchée sur Ianseo. Il s'installe dans `Modules/Custom/resultanseo/` et a sa propre entrée
  **Result'Anseo** dans la barre de menus d'Ianseo, avec les écrans du module en sous-menus.
  Ouvrir une compétition depuis le module y ramène, compétition ouverte.
  - Menu par étape, tuiles, raccourcis F4 / F5 / F6 / F10, double-clic.
  - Écrans : Concours, Jury – Arbitres – Entraîneurs, Engagements (recherche dans la base des
    licences), génération et affectation des cibles, saisie des résultats, tireurs à égalité,
    édition du classement par épreuve Ianseo, tirs hors épreuve en fin de liste (général,
    régional, départemental ; PDF et CSV),
    liens vers Ianseo.
  - Tout est écrit dans les tables d'Ianseo, par ses propres fonctions quand elles existent
    (`saveField()`, `updateSession()`, `deleteArcher()`, recalcul des classements de
    `UpdateQuals.php`). Le module ne garde aucune donnée à lui.
  - Tarif et paiement de chaque engagement lus dans la Greffe quand elle est installée.
  - Voir `standalone/resultanseo/README.md`.

## Non publié - Greffe, module autonome

- Ajout de `standalone/greffe/` (0.1.0) : la greffe d'une compétition dans Ianseo, sans Compet+.
  Elle s'installe dans `Modules/Custom/greffe/`, menu **Modules ▸ Greffe**.
  - Guichet par club : on coche un archer entier ou un seul départ, avec le dégressif par rang de
    départ ; moyen de paiement, avoir de club, annulation.
  - Accueil : présence, pièces, exonération.
  - Tarifs et réglages.
  - Bilan financier à l'écran, en CSV et en PDF ; factures numérotées en PDF.
  - Même caisse que Compet+ et Quiver+ : mêmes enregistrements `CompetPlusGreffe`, mêmes marques
    Ianseo, même calcul (`lib/Ledger.php` copié de Compet+ par `tools/sync-ledger.sh` ; la dérive est
    détectée par `tests/check-ledger.sh`).
  - Paiement départ par départ : nécessite la version de Compet+ qui comprend `allocations[].entryId`.
  - Voir `standalone/greffe/README.md`.

## Non publié - eArchery devient un vrai jeu, module autonome

- Ajout de `standalone/earchery/` (0.2.0) : un vrai petit jeu de tir à l'arc pour le Compet+ Store,
  installé dans `Modules/Custom/earchery/`.
  - Trois niveaux, vent, arc à bander puis relâcher, médailles.
  - Classement par niveau conservé dans `ModulesParameters`.
  - Voir `standalone/earchery/README.md`.

## Non publié - Records et Contrôle des feuilles en modules autonomes

- Ajout de `standalone/records/` (0.4.0) et `standalone/check-scorecard/` (0.3.0). Ce sont les
  versions autonomes, pour le Compet+ Store, des modules Records et Contrôle des feuilles de marque.
  - Elles s'installent dans `Modules/Custom/records/` et `Modules/Custom/check-scorecard/`, sans le
    socle `core/`.
  - Elles ont la même interface simple que le Tirage au sort.
  - Elles utilisent les mêmes tables Ianseo, donc les données existantes sont reprises telles
    quelles.
- Records : un import ou un enregistrement ne renomme plus une liste existante. Le défaut existe
  aussi dans `api/ianseo/records.service.php`, mais il n'y est pas corrigé.

## Non publié - premier module autonome pour le Compet+ Store

- Ajout de `standalone/toss/` : le module Tirage au sort en version **autonome**. Il s'installe tel
  quel dans `Modules/Custom/toss/` par le Compet+ Store (store.competplus.fr), sans le socle
  `core/`.
  - L'historique est conservé dans `ModulesParameters`, par compétition.
  - Le serveur revérifie chaque preuve.
  - Le format de preuve est le même que celui de `modules/toss`.
  - Voir `standalone/toss/README.md`.
- Les prochains modules suivront le même chemin, un dossier ou un dépôt par module. Une fois tous
  les modules publiés séparément sur le store, le bouton « [update module] » de la plateforme
  pourra disparaître.

## v0.2.22 - fix : `$CFG` perdu quand un module require la chaîne de bootstrap Ianseo depuis une méthode

- Bug réel trouvé sur une installation en production (rule-builder cassait,
  les autres modules non) : `core/adapters/ianseo/database/bootstrap.php`
  fait `require_once($rootConfig)` sans jamais déclarer `global $CFG;`
  d'abord. `require_once` exécute le fichier requis dans la portée de
  l'appelant — quand cette chaîne démarre depuis l'intérieur d'une méthode
  (ex. `RuleBuilderExportService::__construct()`, volontairement paresseux
  pour permettre des tests unitaires avec un repository factice — voir
  `modules/rule-builder/README.md`), `$CFG = new StdClass();` du
  `config.php` d'Ianseo atterrissait dans la portée locale de cette
  méthode et disparaissait dès son retour. Résultat : chaque fonction
  cœur d'Ianseo qui fait elle-même `global $CFG;` (`SelectLanguage()`,
  `safe_r_con()`, `CheckTourSession()`, ...) voyait ensuite `$CFG` à
  `null` pour le reste de la requête — d'où des `Attempt to read/assign
  property ... on null` dans `Common/Globals.inc.php`/`config.php`, et
  `safe_r_con()` qui rapportait « Read Server not reachable » puisque
  `mysqli_connect()` recevait un host/user/pass `null`.
- Le module `gdpr` n'était pas touché car son service require son
  repository au niveau fichier (`GdprPublishService.php` ligne 2, hors
  classe) — donc toujours depuis la portée globale réelle, jamais depuis
  une méthode.
- Correctif : `bootstrap.php` déclare maintenant `global $CFG, $INFO,
  $WRIT_CON, $READ_CON, $ERROR_REPORT;` avant son `require_once` — rend
  le chargement robuste quelle que soit la portée (méthode ou globale)
  d'où un module déclenche la chaîne de bootstrap, sans toucher au design
  testable de `RuleBuilderExportService`.
- Vérifié par reproduction réelle : installation Ianseo de test +
  MariaDB scratch + `php -S`, bug reproduit avant le correctif (erreurs
  fatales identiques à celles remontées en production), confirmé résolu
  après (l'endpoint se connecte et interroge réellement la base).
- Voir `modules/rule-builder/CHANGELOG.md` pour le fil complet du
  diagnostic (3 correctifs successifs sur `api/rule-builder.php` avant
  d'isoler cette cause réelle).

## v0.2.21 - New module : rule-builder

- Module qui exporte le règlement configuré du concours ouvert (divisions, catégories, épreuves, distances, blasons, départs) en JSON, dans le format exact que produit le générateur statique de compet+ (`scripts/rules/generate-fr-ianseo-sets.js`) — permet de repartir d'un concours réel déjà configuré plutôt que de retaper un règlement à la main.
- Diffère volontairement d'un règlement statique sur 3 points documentés dans le README : `ToSubRule` absent (ce n'est pas une colonne Ianseo réelle), âges de catégories exportés tels quels sans décalage de saison (les données réelles d'un concours ouvert ne permettent pas de distinguer un décalage appliqué à la création d'une modification manuelle ultérieure), lignes SubClass fusionnées dans `Classes.items` (comme le fait le générateur statique).
- Voir modules/rule-builder/README.md pour le détail et modules/rule-builder/CHANGELOG.md.

## v0.2.20 - gdpr : 3 onglets (participants, impressions, publication) + écriture RGPD

- Module gdpr passe d'un simple écran de publication à 3 onglets : Liste des participants (case « RGPD privé » par participant, écriture immédiate), Impressions (2 documents anonymisés — liste des participants, classement qualificatif), Publication internet (écran existant, inchangé).
- Le module devient aussi écrivain du flag RGPD (jusqu'ici lecture seule, seul Compet+ écrivait) — même table, format de clé revu pour que les deux systèmes puissent écrire sans se marcher dessus (voir modules/gdpr/README.md « Storage »).
- Mode test : l'aperçu de la publication internet fonctionne désormais même sans identifiants ianseo.net configurés pour le tournoi.
- Voir modules/gdpr/CHANGELOG.md pour le détail.

## v0.2.19 - New module : gdpr

- Module qui publie les résultats vers ianseo.net comme l'écran natif « Envoi vers Ianseo.net », en remplaçant automatiquement les archers ayant refusé la publication publique (flag RGPD de Compet+) par un pseudonyme avant l'envoi.
- Réutilise les identifiants ianseo.net déjà saisis par l'organisateur sur l'écran natif — aucune configuration supplémentaire.
- Voir modules/gdpr/README.md pour le périmètre couvert et l'étape de vérification recommandée avant utilisation en production.
## v0.2.21 - checkScorecard et records en JS pure

- Suppression des backends PHP propres aux modules `check-scorecard` et `records` (`modules/*/api/*.php`, `IanseoRecordsRepository.php`) : toutes leurs lectures/écritures passent désormais par le canal partagé `api/data.php`, comme les autres modules 100% JS.
- Ajout de `api/ianseo/check-scorecard.service.php` et `api/ianseo/records.service.php` (logique SQL inchangée, migrée depuis les anciens fichiers PHP des modules).
- Correction d'un défaut d'ACL côté `api/data.php` : `check-scorecard` et `records` étaient jusqu'ici accessibles via un contrôle générique unique ; ils ont maintenant chacun leur propre garde ACL (`AclQualification` / `AclModules`+`fftaRecords`), conforme à leur `module.manifest.js`.
- `check-scorecard` et `records` gagnent `'lab'`/`'competplus'` dans `runtimeCompatibility` et un mock lab complet (sessions, aires de records, records, records battus).
- Changement de comportement pour `records` : sans tournoi actif en session, les actions échouent désormais proprement au lieu d'opérer silencieusement sur le tournoi le plus récent de l'installation.
- Modules PHP-privés restants : `beursault` uniquement (hors périmètre de ce chantier).

## v0.2.18 - New module : checkScorecard

- Module qui permet de confirmer des feuilles de marques
- Ce module permet aussi d'enlever la confirmation d'une feuille de marque qui peut bloquer Scorekeeper de saisie

## v0.2.17 - fix bugs

- Selection des modules a activer sans tournois selectionnés.

## v0.2.16 - Simple-menu

- Module simple-menu qui permet de remplacer l'ordre des menus ianseo.
- Chargement optimisé de ffta-modules

## v0.2.15 - Rulebook etoffe pour les organisateurs

- Module rulebook v0.3.0 : 37 nouvelles fiches verifiees dans le reglement officiel Version Mai 2026 (terrain, lignes et espacements, formats et phases finales, temps de tir, para), nouvelle section « Organisation d'un concours », version du reglement affichee. Voir modules/rulebook/CHANGELOG.md.

## v0.2.14 - UX neophyte (audit ergonomique applique)

- Navigation : champ `audience` + `navigation.order` dans les manifests. Premier lancement = profil organisateur (wiki dev, eArchery, Hauts Faits desactives par defaut, reactivables dans Parametres). Nav triee par usage terrain : l'Assistant devient la page d'accueil.
- Beursault : visible uniquement pour les competitions SetFrBeursault (eligibilite manifest).
- Wording : purge du jargon technique dans les i18n fr/en (crypto, SQL, TNR, PoC, adaptateurs), vouvoiement uniforme, libelles orientes benefice. Onglets records renommes « Ce concours » / « Catalogue permanent ».
- Premiere visite : encart d'intro par module (cle i18n `<module>.intro`), repliable definitivement (memorise dans les settings). Rendu centralise dans le shell.
- Toss : parcours guide « 1. Verrouiller » -> « 2. Reveler » avec une seule action primaire contextuelle ; preuve et details techniques replies dans des blocs « avance ».
- Records : parcours en 3 etapes numerotees, suppression de zone via modale de confirmation explicite (decompte des records, bouton rouge) au lieu de confirm(), banniere de celebration quand des records sont battus, modele CSV telechargeable dans l'import, boutons migres vers cp-btn.
- League : selecteur de tournois (nouvelle action API `listTournaments`) pour le tournoi principal et l'ajout de manches — fini les codes tapes a la main ; avertissements reformules en langage humain avec action corrective ; bouton « Configurer le championnat » ; bouton de bareme par categorie avec libelle visible.
- Beursault : chargement automatique (ouverture + changement de filtre), focus preserve pendant la saisie (corrige une perte de focus a chaque frappe), Entree = case suivante comme un tableur, infobulle expliquant le statut « A verifier ».
- Export FFTA : ecran reduit au telechargement du fichier federal ; onglets de non-regression visibles uniquement en mode developpeur.
- Impressions : description orientee tache, aide contextuelle sur les feuilles de marque, badge technique retire.
- Assistant : badge « PoC » remplace, liens « Faire maintenant -> » vers les modules concernes (impressions, export, records).
- Rule Book : ouverture du PDF officiel directement a la page de la fiche consultee.
- Core : composant CpConfirm (confirmations destructives), styles ffta-intro-card et ffta-advanced, alias ffta-button (3e classe de bouton fantome, utilisee par records).
- Fix : la modale de parametres league extrait le code du tournoi meme si l'utilisateur choisit l'entree complete « CODE - Nom (date) » du selecteur.

## v0.2.13 - Harmonisation UX/UI (12 constats d'audit)

- Tokens : alias de compatibilite pour les familles historiques (--cp-*, --c-*, variantes --ffta-*) vers le referentiel officiel ; ajout de --ffta-radius-lg et --ffta-space-2. Les fallbacks en dur des modules deviennent inertes : la palette converge.
- Accent par module : --ffta-module-accent est pose sur l'outlet depuis manifest.navigation.accentColor ; les couleurs primaires/accent des modules en derivent (kickers, tabs, chips...).
- Boutons : styles pour cp-button / cp-button--primary (utilises par le shell et 9 modules mais jamais definis) en alias de cp-btn ; ajout du variant --icon.
- En-tete de page : styles core pour .ffta-page__header et .ffta-kicker ; nouveau composant core/ui/components/CpPageHeader.js (kicker + h1 + description + badge).
- Alertes : styles pour cp-alert (+ --danger/--warning/--info/--success), utilise partout mais jamais defini.
- Badges : variants ffta-badge--accent / --neutral / --outline.
- Tables : modificateur cp-table--compact. Formulaires : utilitaire ffta-filter-bar.
- Scoping : tous les CSS de modules (et la partie non scopee de utilities.css) sont desormais sous .ffta-modules-shell - plus de fuite vers la page hote Ianseo.
- Echelles : border-radius et box-shadow normalises sur les tokens ; font-weight 800/900 -> token bold ; breakpoints standardises 560/760/920/1100 ; letter-spacing des kickers unifie (.08em).
- Impression : core/ui/styles/print.css commun (charge par index.php, media print) ; @page locaux retires ; selecteurs print errones d'assistant corriges (.ffta-shell__header).
- Gouvernance : docs/ui-guidelines.md, checklist UI dans create-module.md, scripts/lint-ui.cjs (npm run lint:ui).
- package.json : fusion des deux cles "scripts" dupliquees (bug preexistant), version 0.2.13.

## v0.2.10 - Simple scores editor example

- Added `modules/simple-scores`, a simple non-MVVM module with an `index.js` page.
- Demonstrates qualification score listing, editing, write ACL checks and ranking recalculation.
- Added `app.data.scores.recalculateQualificationRanking()`.
- Added Lab support for simple module custom index pages.

## v0.2.8 - Lab module URL fix

- Fixed export-ffta module URLs by resolving API and test dataset paths from import.meta.url instead of current browser route.
- Prevents nested relative paths such as modules/export-ffta/api/modules/export-ffta/api/... in Vite Lab.

## v0.2.5 - Developer Wiki module

- Added `modules/developer-wiki`, an embedded SDK/Lab wiki for beginner-friendly module development.
- Added step-by-step guides for simple manifest-first modules and MVVM modules.
- Added examples for qualification score reading/writing, Lab testing and certification workflows.
- Added AI-friendly prompts and release checklists directly inside the module.
- Registered the wiki in the Lab module list and ACL mock profiles.

## v0.2.4 - Lab generator and module certification

- Added a Fake Competition Generator in the Lab with configurable archers, sessions, archers per target and deterministic seed.
- Added a persistent generated competition scenario backed by localStorage.
- Added Module Certification with manifest, ACL, i18n, write-permission and Lab data checks.
- Added certification status badge and last-run metadata per module.
- Documented the generator/certification workflow.

## v0.2.3 - Dev mode configuration

- Added `config/ffta-modules.config.js` and development example config.
- Added `app.dev` service with channel-based log activation.
- Updated `app.logger` to respect dev mode and log levels.
- Added optional console traces for runtime, ACL, data and HTTP API calls.
- Added optional `window.__FFTA_APP__` / `window.__FFTA_DEV__` debug handles.
- Added optional floating dev badge in the Ianseo shell.
- Added Dev mode toggle in the Lab sidebar.

## v0.2.2 - SDK packs and Lab scenarios

- Added SDK services: `app.ui`, `app.files`, `app.logger`, `app.validation`.
- Expanded `app.data` with entries, scores, targets, clubs, divisions and classes helpers.
- Added write helpers for qualification scores and target assignment.
- Extended `api/data.php` with the matching read/write actions and server-side ACL checks.
- Extended the Lab with API modes, data scenarios, theme switch and device frame switch.
- Added Lab templates for simple read-only, simple read/write, export helper and MVVM modules.
- Added documentation in `docs/sdk-packs-and-lab.md`.

## 0.2.1 - FFTA Modules Lab

- Added `lab/`, a Vite-powered local Ianseo simulator for SDK/module development.
- Added mock ACL profiles, tournament data, entries, qualification scores and target listing.
- Added lab controls for module selection, ACL profile, language, API delay and API error simulation.
- Added manifest validation feedback for classic and simple modules.
- Updated `app.data` read helpers to accept options, including module-aware ACL checks.

## 0.1.0

- Initial architecture scaffold.