#!/usr/bin/env bash
# Syntax checks (php -l, node --check) and the placement rules that need no database:
# pasted lists (rank + code, licence or name), seed n -> place of qualification rank n, empty places.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in "$DIR"/*.php "$DIR"/lib/*.php; do php -l "$f" >/dev/null; done
node --check "$DIR/assets/placement.js"
php -r '
function StrSafe_DB($v) { return "\x27" . addslashes((string)$v) . "\x27"; }
require $argv[1];
$pool = [
  ["key" => "1-0", "code" => "1304008", "name" => "Les Archers de Démo"],
  ["key" => "2-0", "code" => "1306001", "name" => "Compagnie d’Exemple"],
  ["key" => "3-0", "code" => "0405012", "name" => "Arc Club Fictif"],
  ["key" => "3-1", "code" => "0405012", "name" => "Arc Club Fictif (2)"],
  ["key" => "4-0", "code" => "1307003", "name" => "Flèche du Port"],
];
$cur = ["3-0", "3-1", "4-0", "1-0", "2-0"];
$p = fn($t) => rrp_parse_paste($t, $pool, $cur);
$slots = [["rank" => 1], ["rank" => 2], ["rank" => 3], ["rank" => 4]];
$checks = [
  [$p("1\t1304008\n2;COMPAGNIE D\x27EXEMPLE")["order"], ["1-0", "2-0", "3-0", "3-1", "4-0"]],
  [$p("3 fleche du port")["order"], ["3-0", "3-1", "4-0", "1-0", "2-0"]],
  [$p("1. Flèche du Port\n2 Club Inconnu")["unknown"], ["2 Club Inconnu"]],
  [$p("1 0405012\n2 0405012")["order"], ["3-0", "3-1", "4-0", "1-0", "2-0"]],
  [$p("2 0405012")["order"], ["3-1", "3-0", "4-0", "1-0", "2-0"]],
  [$p("Arc Club Fictif (2)\nLes Archers de Démo")["order"], ["3-1", "1-0", "3-0", "4-0", "2-0"]],
  [$p("9 1304008")["order"], ["3-0", "3-1", "4-0", "2-0", "1-0"]],
  [rrp_mapping($slots, ["a", "b"]), [1 => "a", 2 => "b", 3 => "", 4 => ""]],
  [rrp_clean_order(["x", "1-0", "", "1-0", "2-0", ""], ["1-0" => 1, "2-0" => 1, "3-0" => 1], ["3-0"]), ["1-0", "", "2-0", "3-0"]],
  [rrp_split_key("12-1"), [12, 1]], [rrp_split_key("12"), null],
  [rrp_norm("Compagnie d’Exemple"), rrp_norm("COMPAGNIE D\x27EXEMPLE")],
];
$bad = 0;
foreach ($checks as $i => [$got, $want]) {
  if ($got !== $want) { $bad++; fwrite(STDERR, "échec $i : " . json_encode($got, JSON_UNESCAPED_UNICODE) . " au lieu de " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"); }
}
if ($bad) exit(1);
echo count($checks) . " règles vérifiées\n";
' "$DIR/lib/placement.php"
echo "OK"
