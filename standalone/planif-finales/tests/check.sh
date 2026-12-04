#!/usr/bin/env bash
# Syntax checks (php -l, node --check) and the rules that need no database: phases of a bracket,
# match numbers, byes of the first phase, the targets of a block (1 or 2 archers per target,
# empty target between duels), the bits of EvFinalAthTarget, the check of a plan.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in "$DIR"/*.php "$DIR"/lib/*.php; do php -l "$f" >/dev/null; done
node --check "$DIR/assets/planif.js"
php -r '
function StrSafe_DB($s) { return "\x27" . addslashes((string)$s) . "\x27"; }
require $argv[1];
$fails = 0;
$eq = function ($got, $want, $what) use (&$fails) {
  if ($got !== $want) { $fails++; echo "FAIL $what: ", var_export($got, true), " != ", var_export($want, true), "\n"; }
};
$throws = function (callable $f, $what) use (&$fails) {
  try { $f(); $fails++; echo "FAIL $what: no error\n"; } catch (InvalidArgumentException $e) {}
};
$eq(pf_grid_phases(8), [8, 4, 2, 1, 0], "phases of a 1/8 bracket");
$eq(pf_grid_phases(12), [16, 8, 4, 2, 1, 0], "phases of a 1/12 bracket");
$eq(pf_grid_phases(2), [2, 1, 0], "phases of a 1/2 bracket");
$eq(array_map(fn($g) => pf_phase_label(12, $g), [16, 8, 1, 0]), ["1/12", "1/8", "Petite finale", "Finale"], "labels");
$eq(pf_pairs(0), [[0, 1]], "final"); $eq(pf_pairs(1), [[2, 3]], "bronze");
$eq(pf_pairs(4), [[8, 9], [10, 11], [12, 13], [14, 15]], "quarter finals");
$eq([pf_phase_bit(0), pf_phase_bit(1), pf_phase_bit(2), pf_phase_bit(8)], [1, 2, 4, 16], "GrBitPhase");
// Ianseo grid of the 1/8 (positions of the seeds)
$grid = [16=>[1,1],17=>[16,16],18=>[9,9],19=>[8,8],20=>[5,5],21=>[12,12],22=>[13,13],23=>[4,4],24=>[3,3],25=>[14,14],26=>[11,11],27=>[6,6],28=>[7,7],29=>[10,10],30=>[15,15],31=>[2,2]];
$eq(pf_played(8, 8, $grid, 14), [[18,19],[20,21],[22,23],[24,25],[26,27],[28,29]], "14 archers in 1/8: seeds 1 and 2 have a bye");
$eq(count(pf_played(8, 8, $grid, 16)), 8, "16 archers: 8 duels");
$eq(count(pf_played(8, 4, $grid, 5)), 4, "later phase: always full");
// 1/12: GrPosition2 0 = bye
$g12 = [32=>[1,1],33=>[32,0],34=>[17,17],35=>[16,16]];
$eq(pf_played(12, 16, $g12, 24), [[34, 35]], "1/12: top seed bye");
// layouts
$l = pf_layout([[8,9],[10,11]], 5, 1, 0);
$eq([$l["slots"], $l["width"]], [[8=>[5,"0005"],9=>[6,"0006"],10=>[7,"0007"],11=>[8,"0008"]], 4], "1 per target");
$l = pf_layout([[8,9],[10,11]], 5, 1, 1);
$eq([$l["slots"][10], $l["width"]], [[8,"0008"], 5], "1 per target with an empty target");
$l = pf_layout([[8,9],[10,11],[12,13]], 1, 2, 0);
$eq([$l["slots"][8], $l["slots"][9], $l["slots"][12], $l["width"]], [[1,"0001A"], [1,"0001B"], [3,"0003A"], 3], "2 per target");
$l = pf_layout([[8,9],[10,11],[12,13]], 1, 2, 1);
$eq([$l["slots"][12], $l["width"]], [[5,"0005A"], 5], "2 per target with an empty target");
$eq(pf_layout([], 3, 1, 1)["width"], 0, "no duel");
// plan check
$events = [["key" => "0|S1", "code" => "S1", "team" => 0, "phases" => [["phase" => 4, "pairs" => [[8,9]]], ["phase" => 2, "pairs" => [[4,5]]]]]];
$days = ["2026-11-29"];
$ok = pf_plan_clean(["field" => ["from" => 1, "to" => 20], "slots" => [["id" => "s1", "date" => "2026-11-29", "time" => "14:00", "len" => 30]],
  "blocks" => [["ev" => "0|S1", "phase" => 4, "slot" => "s1", "start" => 3, "ath" => 2, "gap" => 1], ["ev" => "0|GONE", "phase" => 4, "slot" => "s1", "start" => 1]]], $events, $days);
$eq($ok["blocks"], [["ev" => "0|S1", "phase" => 4, "slot" => "s1", "start" => 3, "ath" => 2, "gap" => 1]], "plan kept, event gone from Ianseo dropped");
$throws(fn() => pf_plan_clean(["field" => ["from" => 5, "to" => 2]], $events, $days), "field backwards");
$eq(pf_plan_clean(["field" => ["from" => 1, "to" => 9], "slots" => [["id" => "a", "date" => "2026-11-30", "time" => "10:00", "len" => 30]]], $events, $days)["slots"][0]["date"], "2026-11-30", "a day after the competition dates is allowed");
$throws(fn() => pf_plan_clean(["field" => ["from" => 1, "to" => 9], "slots" => [["id" => "a", "date" => "2026-02-30", "time" => "10:00", "len" => 30]]], $events, $days), "not a real day");
$throws(fn() => pf_plan_clean(["field" => ["from" => 1, "to" => 9], "slots" => [["id" => "a", "date" => "2026-11-29", "time" => "25:00", "len" => 30]]], $events, $days), "bad time");
$throws(fn() => pf_plan_clean(["field" => ["from" => 1, "to" => 9], "slots" => [["id" => "a", "date" => "2026-11-29", "time" => "10:00", "len" => 30]],
  "blocks" => [["ev" => "0|S1", "phase" => 4, "slot" => "a", "start" => 1], ["ev" => "0|S1", "phase" => 4, "slot" => "a", "start" => 5]]], $events, $days), "phase placed twice");
$throws(fn() => pf_plan_clean(["field" => ["from" => 1, "to" => 9], "slots" => [], "blocks" => [["ev" => "0|S1", "phase" => 4, "slot" => "x", "start" => 1]]], $events, $days), "block without slot");
echo $fails ? "$fails check(s) failed\n" : "all checks passed\n";
exit($fails ? 1 : 0);
' "$DIR/lib/planif.php"
