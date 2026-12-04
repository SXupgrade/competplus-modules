#!/usr/bin/env bash
# Syntax checks (php -l, node --check) and the rules that need no database: Ianseo's targets text
# read and written back, zones that overlap, consecutive targets grouped, Ianseo's own computation
# of the zones from the archers placed.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in "$DIR"/*.php "$DIR"/lib/*.php; do php -l "$f" >/dev/null; done
node --check "$DIR/assets/fop.js"
php -r '
require $argv[1];
$fails = 0;
$eq = function ($got, $want, $what) use (&$fails) {
  if ($got !== $want) { $fails++; echo "FAIL $what: ", var_export($got, true), " != ", var_export($want, true), "\n"; }
};
$throws = function (callable $f, $what) use (&$fails) {
  try { $f(); $fails++; echo "FAIL $what: no error\n"; } catch (InvalidArgumentException $e) {}
};
$z = fp_parse("1-12@18@Classique@Trispot 40, 13-20@18@Poulies, 21@25, #22-#24@18@@60 cm, x@1, 0-3");
$eq($z, [
  ["from" => 1, "to" => 12, "dist" => "18", "label" => "Classique", "face" => "Trispot 40"],
  ["from" => 13, "to" => 20, "dist" => "18", "label" => "Poulies", "face" => ""],
  ["from" => 21, "to" => 21, "dist" => "25", "label" => "", "face" => ""],
  ["from" => 22, "to" => 24, "dist" => "18", "label" => "", "face" => "60 cm"],
], "Ianseo targets text read, # allowed, garbage skipped");
$eq(fp_serialize($z), "1-12@18@Classique@Trispot 40,13-20@18@Poulies,21@25,22-24@18@@60 cm", "written back the same, empty ends trimmed");
$eq(fp_serialize([["from" => 5, "to" => 6, "dist" => "18", "label" => "A, B @ C", "face" => ""], ["from" => 1, "to" => 2]]), "1-2,5-6@18@A B C", "commas and @ cannot leak, zones sorted");
$throws(fn() => fp_serialize([["from" => 1, "to" => 10], ["from" => 8, "to" => 12]]), "zones overlap");
$throws(fn() => fp_serialize([["from" => 6, "to" => 2]]), "backwards");
$throws(fn() => fp_serialize([["from" => 0, "to" => 2]]), "target 0");
$g = fp_group([3 => ["k" => "a"], 1 => ["k" => "a"], 2 => ["k" => "a"], 5 => ["k" => "a"], 6 => ["k" => "b"]], fn($x) => $x["k"]);
$eq(array_map(fn($x) => [$x["from"], $x["to"]], $g), [[1, 3], [5, 5], [6, 6]], "consecutive targets with the same key, a hole splits");
$arch = [
  ["t" => 1, "l" => "A", "dist" => "18m", "face" => "Trispot 40", "divn" => "Classique"],
  ["t" => 1, "l" => "B", "dist" => "18m", "face" => "Trispot 40", "divn" => "Classique"],
  ["t" => 2, "l" => "A", "dist" => "18m", "face" => "Trispot 40", "divn" => "Poulies"],
  ["t" => 3, "l" => "A", "dist" => "18m", "face" => "Blason 60", "divn" => "Jeunes"],
  ["t" => 4, "l" => "A", "dist" => "18m", "face" => "Blason 60", "divn" => "Jeunes"],
  ["t" => 4, "l" => "B", "dist" => "18m", "face" => "Blason 40", "divn" => "Nu"],
];
$eq(fp_auto_zones($arch), [
  ["from" => 1, "to" => 2, "dist" => "18m", "label" => "Classique · Poulies", "face" => "Trispot 40"],
  ["from" => 3, "to" => 3, "dist" => "18m", "label" => "Jeunes", "face" => "Blason 60"],
  ["from" => 4, "to" => 4, "dist" => "18m", "label" => "Jeunes · Nu", "face" => "Blason 40 + Blason 60"],
], "zones from the archers placed: same face and distance in a row");
$eq([fp_add_minutes("11:30", 45), fp_add_minutes("23:50", 20)], ["12:15", "00:10"], "add minutes");
echo $fails ? "$fails check(s) failed\n" : "all checks passed\n";
exit($fails ? 1 : 0);
' "$DIR/lib/fop.php"
