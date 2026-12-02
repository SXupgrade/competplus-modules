# Changelog — Greffe

## 0.4.2

- **Suit le module Apparence.** Les couleurs du module lisent les variables `--app-…` publiées par
  Apparence quand un thème est actif (mode sombre, préréglages, couleurs personnalisées) ; sans
  thème, ou sans le module, rien ne change. Les variables du module sont déclarées sur `:root` pour
  que ses fenêtres et messages, ajoutés en bas de page, les voient aussi.

## 0.4.1

- **Case « Masquer les payés »** dans la liste de gauche du guichet. Elle cache les archers qui
  n'ont plus rien à payer dans le départ choisi (payés, exonérés, gratuits) et les clubs soldés,
  en mode Clubs comme en mode A–Z ; il ne reste que ce qui est à encaisser. « Tout cocher » suit
  ce qui est affiché. Le choix est mémorisé pendant la session.

## 0.4.0

- **Option « Encaisser = présent »** (Tarifs et réglages › Pièces à l'accueil, et dans
  l'assistant, où elle est cochée par défaut). À l'encaissement, les archers concernés sont marqués
  présents, dans le module et dans Ianseo (AccEntries 1), sauf s'il leur manque une pièce
  obligatoire alors que l'option des pièces est active. Clé `cfg.checkInOnPayment`, ignorée par
  Compet+.
- **Liste de gauche en deux modes.**
  - « Clubs » : comme avant.
  - « A–Z » : les archers par ordre alphabétique. Un clic ajoute l'archer à la **Sélection**, à
    droite, avec ses départs dus ; un second clic le retire.
- **Filtre par départ** (Tous, Samedi matin…) : seuls les archers de ce départ apparaissent, et
  « Tout cocher » ne coche que ce départ. Les autres départs restent visibles, grisés.
- **Sélection de plusieurs archers de plusieurs clubs.**
  - Les cases cochées restent cochées quand on change de club ; la barre d'encaissement indique
    « n départs · n archers · n clubs ».
  - Un seul encaissement les règle tous : paiement « groupe », le format que Quiver+ utilise déjà.
  - « Décocher » vide tout.

## 0.3.0

- **Tarifs par âge de début de classe.** Un tarif peut prendre « les classes qui débutent de … à … ans »
  (`ClAgeFrom`, Ianseo › Divisions et classes). Ses classes se calculent toutes seules, dans
  l'assistant comme dans Tarifs et réglages. On se fonde sur l'âge de début et non de fin, parce
  que la fin varie selon la période de la saison (U21 jusqu'à 19 ou 20 ans).
  - Le serveur recalcule la liste depuis Ianseo à chaque enregistrement et la stocke en codes de
    classe : Compet+ et Quiver+ facturent pareil.
  - Si des tarifs se chevauchent, le plus étroit est enregistré en premier et l'emporte (Senior 3
    60–127 passe devant Adulte 19–127).
  - Un tarif à bornes qui ne couvre aucune classe ne s'applique à personne, au lieu de s'appliquer
    à tout le monde.
- **Assistant : nouvelle règle.** Il propose Jeune pour les classes qui débutent à 18 ans ou avant
  (Découverte 1–127 comprise) et Adulte pour celles qui débutent à 19 ans ou après. Il n'y a plus
  de tarif séparé par classe.

## 0.2.0

- **Assistant de mise en route** : il s'ouvre quand la compétition n'a aucun tarif, et on peut le
  relancer depuis « Tarifs et réglages ». Il a trois étapes.
  1. **Tarifs**, proposés d'après l'âge des classes de la compétition (Ianseo, Divisions et
     classes) :
     - **Jeune**, 8 € : classes comprises entre 1 et 19 ans ;
     - **Adulte**, 10 € : classes à partir de 20 ans ;
     - une classe qui couvre les deux (par exemple Découverte, 1 à 127 ans) reçoit son propre tarif
       à 8 €, au nom de la classe. Les classes de même tranche d'âge sont regroupées (Découverte
       Homme et Femme donnent « Découverte »).

     Une option ajoute une réduction pour chaque départ supplémentaire (2 € par défaut). Noms,
     prix et tarifs restent modifiables, on peut en ajouter et en retirer.
  2. **Accueil** : pièces à vérifier et option « pas de présent sans les pièces obligatoires ».
  3. **Factures** : organisateur (pré-rempli avec le club organisateur d'Ianseo), adresse,
     SIRET / RNA, mention légale, préfixe des numéros.

  « Plus tard » ferme l'assistant sans le rouvrir ensuite (`cfg.setupDone`, ignoré par Compet+).

## 0.1.3

- **Corrigé : « Erreur d'affichage : Invalid currency code : € ».** La devise d'Ianseo
  (`Tournament.ToCurrency`) est un texte libre, souvent un symbole, que le formatage des montants
  du navigateur refuse. Le module traduit les symboles courants en code ISO (€, euros → EUR ; $ ;
  £ ; Fr. → CHF…). Une devise inconnue est affichée telle que saisie, sans planter.

## 0.1.2

- **Corrigé : page bloquée sur « Chargement de la greffe… »** (signalé sur téléphone). Le script ne
  montrait rien tant que les données n'étaient pas arrivées, et un échec restait invisible. Désormais :
  - le script remplace le texte d'attente dès qu'il démarre ;
  - la requête a un délai de 30 s, et tout échec s'affiche avec sa cause et un bouton « Réessayer »
    (HTTP refusé, délai dépassé, réseau, erreur du script avec le navigateur utilisé) ;
  - un filet dans la page signale au bout de 15 s un script qui n'a jamais démarré (non téléchargé,
    navigateur trop ancien).

## 0.1.1

- **Corrigé : ajout d'un tarif.**
  - Le nouveau tarif s'ajoutait en bas de la liste, sans signe visible ; il apparaît maintenant en
    tête, curseur dans son nom.
  - Les réglages partaient en JSON dans l'adresse de la requête, ce que les pare-feux
    d'hébergeurs refusent souvent (accolades, guillemets). Ils partent maintenant encodés
    (base64url).
  - Un refus du serveur affiche son code HTTP au lieu de « réponse inattendue ».
  - « Enregistrer » prend en compte le champ en cours de saisie.
- **Écran plus dense.**
  - Titre, onglets et chiffres clés sur une seule ligne ; la pastille « Même caisse… » est retirée.
  - Guichet : une ligne par archer (départs, accueil, montant). Exonération, facture individuelle et
    note sont dans un menu « ⋯ », et les paiements du club dans une section repliable.
  - Tarifs : un tableau éditable au lieu de grandes cartes.
  - Les aides sont dans des bulles « ? » discrètes et dans les infobulles, plus en phrases à l'écran.
- **Nouveau : note par archer** (menu « ⋯ »), la même que dans Compet+ et Quiver+.

## 0.1.0

Première version.

- **Guichet.** On choisit un club, puis on coche un archer (tous ses départs) ou un seul départ.
  Le montant suit le dégressif du tarif : 1er départ, 2e départ…, par licence, même avec un
  changement d'arc. Ensuite on choisit le moyen de paiement, avec un libellé libre pour « Autre »
  (HelloAsso…), puis on encaisse. Le montant reste modifiable.
  - Un paiement de club supérieur au dû reste un avoir du club.
  - Annuler un paiement le laisse barré dans le journal.
- **Accueil.** Présence, pièces à vérifier (licence, certificat, pièces configurables) et
  exonération. Option « pas de présent sans les pièces obligatoires ».
- **Tarifs et réglages.**
  - Tarifs par arme, classe et catégorie d'âge, avec un prix par rang de départ.
  - Sans tarif correspondant, le départ prend le prix de la grille Ianseo.
  - Pièces à vérifier, organisateur, mention légale et préfixe des factures.
- **Bilan.**
  - Attendu, encaissé, reste dû, avoirs et exonérations.
  - Détail par moyen de paiement, par tarif et rang, par club, plus le journal.
  - Export CSV et PDF.
- **Factures numérotées** (PDF), dans la même suite que Compet+.
- **Même caisse que Compet+ et Quiver+.**
  - Mêmes enregistrements dans `ModulesParameters` (`CompetPlusGreffe`) et mêmes marques Ianseo.
  - « Accueilli » et « payé » dans AccEntries, « gratuit » dans `Entries.EnPays`.
  - Mêmes montants : `lib/Ledger.php` est la copie du calcul de Compet+.
- **Droits** : fonction « Accréditation » d'Ianseo. En lecture, on voit le guichet et le bilan ; en
  écriture, on encaisse et on modifie les réglages.
