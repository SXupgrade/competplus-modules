#!/usr/bin/env bash
# Syntax checks (php -l, node --check) and the rules that need no database: phase of a MatchNo,
# phase labels, end totals as typed, set points as Ianseo counts them, where a match stands,
# shoot-off arrows.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in "$DIR"/*.php "$DIR"/lib/*.php; do php -l "$f" >/dev/null; done
node --check "$DIR/assets/score.js"
php -r '
require $argv[1];
$fails = 0;
$eq = function ($got, $want, $what) use (&$fails) {
  if ($got !== $want) { $fails++; echo "FAIL $what: ", var_export($got, true), " != ", var_export($want, true), "\n"; }
};
$throws = function (callable $f, $what) use (&$fails) {
  try { $f(); $fails++; echo "FAIL $what: no error\n"; } catch (InvalidArgumentException $e) {}
};
$eq(array_map("sf_grid_of", [0, 1, 2, 3, 4, 7, 8, 15, 16, 31, 32, 63]), [0, 0, 1, 1, 2, 2, 4, 4, 8, 8, 16, 16], "grid phase of a MatchNo");
$eq([sf_phase_label(8, 8), sf_phase_label(12, 16), sf_phase_label(24, 32), sf_phase_label(8, 1), sf_phase_label(8, 0)], ["1/8", "1/12", "1/24", "Petite finale", "Finale"], "labels");
$eq(sf_value_first(14), 16, "1/14 is shot on the 1/16 grid");
$eq(sf_ends(["28", "", "27", "", ""], 5, 30), [28, "", 27], "ends: blanks kept inside, dropped at the end");
$throws(fn() => sf_ends(["31"], 5, 30), "end above the maximum");
$throws(fn() => sf_ends(["2a"], 5, 30), "end not a number");
$throws(fn() => sf_ends(["1", "2", "3", "4", "5", "6"], 5, 30), "too many ends");
$eq(sf_sets([28, 27, 29], [26, 27, 25]), [5, 1, [2, 1, 2], [0, 1, 0], 2, 0], "set points");
$eq(sf_sets([28, ""], [26, 27]), [2, 0, [2, 0], [0, 0], 1, 0], "an end one side has not shot counts for nobody");
$eq(sf_stage(1, 5, [], []), "todo", "nothing shot");
$eq(sf_stage(1, 5, [28, 27, 29], [26, 27, 25]), "live", "5-1 after 3 ends");
$eq(sf_stage(1, 5, [28, 27, 29, 28], [26, 27, 25, 27]), "done", "7-1: over");
$eq(sf_stage(1, 5, [28, 26, 27, 25, 27], [27, 27, 27, 26, 26]), "so", "5-5: shoot-off");
$eq(sf_stage(0, 5, [28, 27, 29, 26, 28], [27, 27, 28, 27, 25]), "done", "cumulative, all ends shot");
$eq(sf_stage(0, 5, [28, 27, 29, 26, 28], [28, 27, 29, 26, 28]), "so", "cumulative tie: shoot-off");
$eq(sf_stage(0, 5, [28, 27], [27, 27]), "live", "cumulative in progress");
$eq(sf_stage(1, 5, [], [], 0, 5), "done", "DNF decides");
$prints = ["X", "10", "9", "8", "M"];
$eq(sf_so(["x", " 10 ", ""], $prints, 3), ["X", "10"], "shoot-off arrows as typed");
$throws(fn() => sf_so(["11"], $prints, 3), "unknown arrow");
$throws(fn() => sf_so(["9", "9"], $prints, 1), "too many arrows");
$eq(sf_tb_prints("LJ ", [["l" => "L", "v" => 10, "p" => "10"], ["l" => "J", "v" => 9, "p" => "9"]]), ["10", "9"], "tie-break letters to prints");
$eq(sf_split("28|27||25"), [28, 27, "", 25], "end scores read back");
$eq(sf_split("|"), [], "no end");
$eq([sf_res("6", 11), sf_res(" ", 11)], [6, ""], "result typed alone");
$throws(fn() => sf_res("12", 11), "result above the maximum");
$eq(sf_stage_res(1, "", ""), "todo", "result: nothing typed");
$eq(sf_stage_res(1, 6, ""), "live", "result: one side only");
$eq(sf_stage_res(1, 6, 2), "done", "result 6-2");
$eq(sf_stage_res(1, 5, 5), "so", "result 5-5: shoot-off");
$eq(sf_stage_res(1, 6, 5), "done", "6-5 without shoot-off arrows: decided");
$eq(sf_stage_res(1, 6, 5, 0, 0, true), "so", "6-5 with shoot-off arrows: Ianseo decides again");
$eq(sf_stage_res(0, 140, 140, 0, 0, true), "so", "cumulative tie");
$eq(sf_stage_res(0, 0, "", 5, 0), "done", "result: DNF");
echo $fails ? "$fails check(s) failed\n" : "all checks passed\n";
exit($fails ? 1 : 0);
' "$DIR/lib/score.php"
