#!/usr/bin/env bash
# Syntax checks (php -l, node --check) and the rules that need no database: times, delays,
# durations, and Ianseo's schedule items turned into the cards shown and printed.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in "$DIR"/*.php "$DIR"/lib/*.php; do php -l "$f" >/dev/null; done
node --check "$DIR/assets/planning.js"
php -r '
require $argv[1];
$fails = 0;
$eq = function ($got, $want, $what) use (&$fails) {
  if ($got !== $want) { $fails++; echo "FAIL $what: ", var_export($got, true), " != ", var_export($want, true), "\n"; }
};
$throws = function (callable $f, $what) use (&$fails) {
  try { $f(); $fails++; echo "FAIL $what: no error\n"; } catch (InvalidArgumentException $e) {}
};
$eq([sp_clean_time("7:05"), sp_clean_time("0705"), sp_clean_time("14h30")], ["07:05", "07:05", "14:30"], "times");
$throws(fn() => sp_clean_time("25:00"), "hour 25");
$throws(fn() => sp_clean_time("abc"), "not a time");
$eq(sp_clean_day("2026-11-29"), "2026-11-29", "day");
$throws(fn() => sp_clean_day("2026-02-30"), "not a real day");
$eq([sp_clean_shift(null), sp_clean_shift(""), sp_clean_shift(0), sp_clean_shift("15"), sp_clean_shift(-1)], [null, null, null, 15, -1], "delays");
$throws(fn() => sp_clean_shift(-5), "negative delay");
$throws(fn() => sp_clean_duration(2000), "too long");
$eq([sp_duration_label(45), sp_duration_label(180), sp_duration_label(90)], ["45 min", "3 h", "1 h 30"], "durations");
$eq([sp_add_minutes("08:15", 180), sp_add_minutes("23:30", 45)], ["11:15", "00:15"], "add minutes");
$it = fn(array $a) => (object)($a + ["Warmup" => false, "Shift" => 0, "UID" => "", "Title" => "", "SubTitle" => "", "Text" => "", "Events" => "", "Comments" => "", "DistanceName" => "", "Session" => "-", "Distance" => "-", "Target" => "", "RowLocation" => ""]);
$sched = ["2026-11-29" => ["" => [
  "16:00" => ["-" => ["-" => [$it(["Type" => "Z", "Start" => "16:00", "Duration" => 30, "Shift" => 15, "UID" => "abc", "Title" => "Remise des prix", "SubTitle" => "Podiums", "Text" => ""])]]],
  "08:15" => ["1" => ["1" => [$it(["Type" => "Q", "Start" => "08:15", "Duration" => 180, "UID" => "1-1-Q", "Title" => "Qualifications", "SubTitle" => "Départ 1", "Text" => "Départ 1", "Comments" => "2 volées d’essai", "Session" => 1, "Distance" => 1, "DistanceName" => "18 m"])]]],
  "14:00" => [
    "8" => ["1" => [$it(["Type" => "I", "Start" => "14:00", "Duration" => 45, "Title" => "Finales", "Text" => "1/8", "Events" => "S2HCL"])]],
    "4" => ["1" => [$it(["Type" => "I", "Start" => "14:00", "Duration" => 45, "Title" => "Finales", "Text" => "1/4", "Events" => "S1HCL"])]],
  ],
]], "Session 3" => ["" => ["Distance 1" => []]]];
$cards = sp_cards($sched, ["Q" => [1 => [1 => []]]]);
$eq(array_map(fn($c) => $c["start"] . " " . $c["kind"], $cards), ["08:15 session", "14:00 finals", "16:00 free"], "cards in time order, finals of one time merged, sessions without a day left out");
$eq($cards[0]["lines"], [["t" => "2 volées d’essai", "i" => true], ["t" => "Départ 1", "i" => false]], "session: notes in italics, then its text");
$eq(array_column($cards[1]["lines"], "t"), ["1/8: S2HCL", "1/4: S1HCL"], "finals lines");
$eq([$cards[2]["end"], $cards[2]["shift"], $cards[2]["sub"], $cards[2]["id"]], ["16:30", 15, "Podiums", "Z:abc"], "free line");
$cards = sp_cards($sched, ["Q" => [1 => [1 => [], 2 => []]]]);
$eq(end($cards[0]["lines"])["t"], "18 m", "several distances: the distance name, as Ianseo prints it");
echo $fails ? "$fails check(s) failed\n" : "all checks passed\n";
exit($fails ? 1 : 0);
' "$DIR/lib/planning.php"
