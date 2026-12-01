# Changelog — Greffe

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
