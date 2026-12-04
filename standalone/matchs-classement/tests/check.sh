#!/usr/bin/env bash
# Syntax checks (php -l, node --check) and the rules that need no database: which rounds send
# their losers on, the places of each placement event, their codes, existing events kept.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in "$DIR"/*.php "$DIR"/lib/*.php; do php -l "$f" >/dev/null; done
node --check "$DIR/assets/classement.js"
php -r '
require $argv[1];
$fails = 0;
$eq = function ($got, $want, $what) use (&$fails) {
  if ($got !== $want) { $fails++; echo "FAIL $what: ", var_export($got, true), " != ", var_export($want, true), "\n"; }
};
$eq([mc_loser_rounds(8), mc_loser_rounds(4), mc_loser_rounds(2), mc_loser_rounds(14), mc_loser_rounds(32)], [[8, 4], [4], [], [8, 4], [32, 16, 8, 4]], "rounds whose losers shoot on");
$eq([mc_code("S1HCL", 9, 16), mc_code("ABCDEFGHIJ", 65, 128)], ["S1HCL916", "ABCDE65128"], "codes fit 10 characters");
$root = ["code" => "S1HCL", "name" => "S1 Homme Arc Classique", "start" => 8, "rank" => 1];
$t = mc_tree($root, [$root + ["parent" => "", "winnerBranch" => false]]);
$eq(array_map(fn($n) => [$n["code"], $n["parent"], $n["start"], $n["from"], $n["to"]], $t), [
  ["S1HCL916", "S1HCL", 4, 9, 16],
  ["S1HCL1316", "S1HCL916", 2, 13, 16],
  ["S1HCL58", "S1HCL", 2, 5, 8],
], "1/8: 9-16 then 13-16 under it, 5-8");
$eq($t[0]["name"], "S1 Homme Arc Classique - places 9-16", "name");
// the example sent by the user: 9-16 and 13-16 made by hand under other codes, 5-8 missing
$ev = [
  $root + ["parent" => "", "winnerBranch" => false],
  ["code" => "S1HCL912", "name" => "pl 9-12", "start" => 4, "rank" => 9, "parent" => "S1HCL", "winnerBranch" => false],
  ["code" => "S1HCL1316", "name" => "pl 13-16", "start" => 2, "rank" => 13, "parent" => "S1HCL912", "winnerBranch" => false],
];
$t = mc_tree($root, $ev);
$eq(array_map(fn($n) => [$n["code"], $n["exists"]], $t), [["S1HCL912", true], ["S1HCL1316", true], ["S1HCL58", false]], "events made by hand kept, only 5-8 to create");
$t = mc_tree($root, [$root + ["parent" => "", "winnerBranch" => false], ["code" => "S1HCL58", "name" => "x", "start" => 0, "rank" => 1, "parent" => "", "winnerBranch" => false]]);
$eq(end($t)["code"], "S1HCL58A", "a code already taken by another event gets a letter");
$t = mc_tree(["code" => "EQ", "name" => "Eq", "start" => 16, "rank" => 1], []);
$eq(array_map(fn($n) => $n["from"] . "-" . $n["to"], $t), ["17-32", "25-32", "29-32", "21-24", "9-16", "13-16", "5-8"], "1/16: every place down to 32");
echo $fails ? "$fails check(s) failed\n" : "all checks passed\n";
exit($fails ? 1 : 0);
' "$DIR/lib/classement.php"
