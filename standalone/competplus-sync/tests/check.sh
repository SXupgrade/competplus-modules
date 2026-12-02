#!/usr/bin/env bash
# Syntax checks (php -l, node --check) and the import's matching rules (no database needed):
# class from category + gender, target labels, club names compared without case/accents/apostrophes.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in "$DIR"/*.php "$DIR"/lib/*.php; do php -l "$f" >/dev/null; done
node --check "$DIR/assets/sync.js"
php -r '
function StrSafe_DB($v) { return "\x27" . addslashes((string)$v) . "\x27"; }
require $argv[1];
$classes = array_map(fn($c) => ["ClId" => $c], ["U15F", "U15H", "S1F", "S1H", "S2F", "DEC"]);
$checks = [
  [cs_resolve_class($classes, "S1", "F"), "S1F"], [cs_resolve_class($classes, "S1", "D"), "S1F"],
  [cs_resolve_class($classes, "S1", "H"), "S1H"], [cs_resolve_class($classes, "DEC", "X"), "DEC"],
  [cs_resolve_class($classes, "U21", "F"), ""], [cs_parse_target("06A"), [6, "A"]], [cs_parse_target("1-012c"), [12, "C"]],
  [cs_parse_target(""), null], [cs_target_label(4, "D"), "04D"], [cs_target_label(0, ""), null],
  [cs_norm_name("Compagnie d’Exemple"), cs_norm_name("COMPAGNIE D\x27EXEMPLE")], [cs_norm_name("Les Archers de Démo"), "les archers de demo"],
];
$bad = 0;
foreach ($checks as $i => [$got, $want]) {
  if ($got !== $want) { $bad++; fwrite(STDERR, "échec $i : " . json_encode($got) . " au lieu de " . json_encode($want) . "\n"); }
}
if ($bad) exit(1);
echo count($checks) . " règles vérifiées\n";
' "$DIR/lib/inscriptions.php"
echo "OK"
