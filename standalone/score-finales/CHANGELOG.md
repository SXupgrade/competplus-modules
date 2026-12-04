# Changelog — Score finales

## 0.1.1 — 2026-12-04

- Saisie du **résultat seul**, sans les volées : points de set (ex. 6-2) ou total en cumul,
  barrage possible à l'égalité. Choix global en haut (*Volées* / *Résultat seul*, retenu par le
  navigateur) et bascule match par match (« résultat seul » / « par volées »).
- Un match déjà en résultat seul dans Ianseo s'ouvre en résultat seul ; un 6-5 après barrage
  corrigé n'ajoute pas de point en trop.

## 0.1.0 — 2026-12-04

- Vue terrain de la saisie des phases finales : un créneau horaire à la fois, chaque match à ses
  cibles (cibles libres signalées), individuels et équipes.
- Saisie volée par volée, points de set et vainqueur calculés en direct ; barrage (flèches et
  « plus près du centre ») dès l'égalité ; abandon (DNF) d'un clic.
- Enregistrement match par match, comme la saisie en tableau d'Ianseo, puis le moteur d'Ianseo
  décide le vainqueur et le passe au tour suivant (perdants des demi-finales en petite finale).
- Avancement par créneau, relecture d'Ianseo toutes les 20 s pour les saisies faites ailleurs.
