# Changelog — Planif finales

## 0.1.3 — 2026-12-04

- Matchs de classement : toutes les épreuves de perdants sont listées, à tous les niveaux (perdants
  des 1/8 pour les places 9-16, puis leurs propres perdants pour les places 13-16, etc.), et plus
  seulement le premier. Chacune est indentée sous son épreuve parente et affiche les places qu'elle
  attribue (« ↳ pl. 9–16 »).

## 0.1.2 — 2026-12-04

- Propagation des horaires : après avoir changé l'heure ou la durée d'un créneau, **↓ Décaler la
  suite** enchaîne les créneaux qui le suivaient ce jour-là, chacun à la fin du précédent selon
  sa durée. **↓ Enchaîner le jour** fait de même pour toute la journée depuis son premier créneau.

## 0.1.1 — 2026-12-04

- Journées : la frise est rangée par jour, même sur une compétition d'un seul jour.
  - **+ Jour** ajoute une journée après la dernière ; **+ Créneau** dans l'en-tête d'un jour
    ajoute un créneau à ce jour.
  - Changer la date dans l'en-tête déplace tous les créneaux du jour ; la liste du créneau le
    change de jour seul ; un bloc glissé sur un créneau d'un autre jour change de jour.
  - Jours hors des dates de la compétition acceptés (finales le lendemain), signalés en orange.

## 0.1.0 — 2026-12-04

- Vue terrain des phases finales : créneaux horaires × cibles, phases des épreuves (individuelles,
  équipes, sous-épreuves des perdants) posées en blocs par glisser-déposer ou d'un clic.
- Par bloc : un ou deux archers par cible, cible vide entre les duels ; byes sans cible.
- Écriture directe dans Ianseo (heure, durée, cibles, archers par cible), comme ses pages de
  programmation ; plan repris de la programmation existante au premier affichage.
- Conflits de cibles, dépassement du terrain, ordre des phases et modifications faites depuis
  dans Ianseo signalés.
