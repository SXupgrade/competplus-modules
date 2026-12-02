# Changelog — Synchro Compet+

## 0.1.0

Première version.
- Liaisons avec inscriptions.competplus.fr (code de synchro) et resultats.competplus.fr (jeton de
  publication), vérifiées avant d'être enregistrées et partagées avec Compet+.
- Import inscriptions → Ianseo avec aperçu : nouveaux inscrits ajoutés, départs manquants créés,
  changements à valider, annulations signalées, jamais de suppression. Mêmes règles que Compet+.
- Cibles envoyées à inscriptions, paiements dans les deux sens avec la Greffe, publication des
  qualifications sur resultats.
- Envois automatiques par flux : tâche planifiée (`sync.php`, cron ou adresse à clé) ou page
  ouverte. Journal des 200 derniers envois.
- Onglet Quiver+ : vérifie Compet+ (installé, identifié) et mène à l'écran d'appairage.
