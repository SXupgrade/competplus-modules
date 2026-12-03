#!/usr/bin/env bash
# Syntax checks (php -l, node --check) and the team rules that need no database: second shoots,
# team field per creation mode, team members and counted scores as Ianseo forms them, ranking,
# mixed rule groups.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in "$DIR"/*.php "$DIR"/lib/*.php; do php -l "$f" >/dev/null; done
node --check "$DIR/assets/equipes.js"
php -r '
function StrSafe_DB($v) { return "\x27" . addslashes((string)$v) . "\x27"; }
require $argv[1];
$a = fn($id, $lic, $div, $cls, $ses, $c1, $c2, $score, $fe = 1, $mx = 0, $status = 0, $c3 = 0, $sub = 0) => [
  "id" => $id, "licence" => $lic, "div" => $div, "cls" => $cls, "sub" => "", "session" => $ses, "status" => $status,
  "c1" => $c1, "c2" => $c2, "c3" => $c3, "subteam" => $sub, "fe" => $fe, "mx" => $mx, "score" => $score, "gold" => 0, "xnine" => 0, "hits" => $score ? 60 : 0];
$E = [
  $a(1, "100A", "CL", "S1H", 1, 10, 0, 560), $a(2, "100A", "CL", "S1H", 2, 10, 0, 570),   // 2 = second shoot
  $a(3, "100B", "CL", "S1H", 1, 10, 0, 550), $a(4, "100C", "CL", "S2H", 1, 10, 0, 540),
  $a(5, "100D", "CL", "S1H", 1, 10, 0, 530), $a(6, "100E", "CO", "S1H", 1, 10, 0, 600), // 6 = other profile
  $a(7, "200A", "CL", "S1H", 1, 20, 0, 500), $a(8, "200B", "CL", "S1H", 1, 20, 0, 0),      // 8 = no score yet
  $a(9, "", "CL", "S1H", 2, 20, 0, 510), $a(10, "", "CL", "S1H", 1, 20, 0, 505, 0),         // 10 = flag No
  $a(11, "300A", "CL", "S1F", 1, 10, 77, 520, 0, 1), $a(12, "300B", "CL", "S1H", 1, 20, 77, 515, 0, 1),
  $a(13, "300C", "CL", "S1H", 1, 20, 77, 525, 0, 1, 3),                                        // 13 = forfeit
  $a(14, "100A", "CO", "S1H", 2, 10, 0, 590),                                                   // other division: first shoot
];
$sec = eq_second_shoots($E);
$club = ["mode" => 1, "mixed" => false, "groups" => [1 => ["n" => 3, "profiles" => ["CL|S1H|", "CL|S2H|"]]]];
$T = eq_teams($club, $E, $sec);
$mixed = ["mode" => 2, "mixed" => true, "groups" => [1 => ["n" => 1, "profiles" => ["CL|S1F|"]], 2 => ["n" => 1, "profiles" => ["CL|S1H|"]]]];
$M = eq_teams($mixed, $E, $sec);
$R = eq_rank($T);
$ids = fn($t) => array_map(fn($m) => $m["id"] . ($m["counted"] ? "" : "*"), $t["members"]);
$checks = [
  [$sec, [2 => 1]],
  [eq_team_field(0, ["c1" => 5, "c2" => 0, "c3" => 9]), 5], [eq_team_field(0, ["c1" => 5, "c2" => 7, "c3" => 9]), 7], [eq_team_field(3, ["c1" => 5, "c2" => 7, "c3" => 9]), 9],
  [$ids($T["10-0"]), ["2", "1", "3", "4*", "5*"]],
  [$T["10-0"]["total"], 1680], [$T["10-0"]["complete"], true],
  [$ids($T["20-0"]), ["9", "7", "8*"]], [$T["20-0"]["total"], 1010], [$T["20-0"]["missing"], 0],
  [array_map(fn($t) => [$t["co"], $t["rank"]], $R), [[10, 1], [20, 2]]],
  [array_keys($M), ["77-0"]], [$ids($M["77-0"]), ["11", "12"]], [$M["77-0"]["total"], 1035],
  [eq_rule_groups(["CL|S1F", "CL|S1H", "CO|S1H"], true, 4, ["S1F" => 1, "S1H" => 0]), [1 => ["n" => 2, "profiles" => ["CL|S1F"]], 2 => ["n" => 2, "profiles" => ["CL|S1H", "CO|S1H"]]]],
  [eq_rule_groups(["CL|S1H"], false, 3, []), [1 => ["n" => 3, "profiles" => ["CL|S1H"]]]],
];
try { eq_rule_groups(["CL|DEC", "CL|S1F"], true, 2, ["DEC" => -1, "S1F" => 1]); $checks[] = ["pas d’erreur", "erreur"]; } catch (InvalidArgumentException $e) { $checks[] = [1, 1]; }
$part = $T; $part["10-0"]["complete"] = false; $checks[] = [array_map(fn($t) => $t["rank"], eq_rank($part)), [1, 0]];
$bad = 0;
foreach ($checks as $i => [$got, $want]) {
  if ($got !== $want) { $bad++; fwrite(STDERR, "échec $i : " . json_encode($got, JSON_UNESCAPED_UNICODE) . " au lieu de " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"); }
}
if ($bad) exit(1);
echo count($checks) . " règles vérifiées\n";
' "$DIR/lib/teams.php"
