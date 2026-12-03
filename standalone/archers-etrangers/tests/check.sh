#!/usr/bin/env bash
# Syntax checks (php -l, node --check) and the rules that need no database: country codes,
# licences, unique numbers, club codes, country guessed from a club, the Ianseo lookup row.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in "$DIR"/*.php "$DIR"/lib/*.php; do php -l "$f" >/dev/null; done
node --check "$DIR/assets/etrangers.js"
php -r '
require $argv[1];
$fails = 0;
$eq = function ($got, $want, $what) use (&$fails) {
  if ($got !== $want) { $fails++; echo "FAIL $what: ", var_export($got, true), " != ", var_export($want, true), "\n"; }
};
$throws = function (callable $f, $what) use (&$fails) {
  try { $f(); $fails++; echo "FAIL $what: no error\n"; } catch (InvalidArgumentException $e) {}
};
$eq(ae_ioc(" lux "), "LUX", "ioc normalised");
$throws(fn() => ae_ioc("FRA"), "FRA refused");
$throws(fn() => ae_ioc("LU"), "2 letters refused");
$eq(ae_licence(" ab 12-3 "), "AB12-3", "licence normalised");
$throws(fn() => ae_licence("999999"), "999999 refused");
$throws(fn() => ae_licence("a/b"), "bad characters refused");
$eq(ae_placeholder(""), true, "empty is generic"); $eq(ae_placeholder("9999999"), true, "9s are generic");
$eq(ae_placeholder("0999999A"), false, "FFTA licence is real");
$eq(ae_next_code("LUX", []), "LUX0001", "first number");
$eq(ae_next_code("LUX", ["LUX0001", "lux0002", "LUX0004"]), "LUX0003", "first free number");
$eq(ae_club_code("Flèche d’Or Esch"), "FLECHEDORE", "club code from name");
$eq(ae_guess_ioc("DUDELANGE", "Luxembourg"), "LUX", "guess from name");
$eq(ae_guess_ioc("STRASSEN", "Lux"), "LUX", "guess from short name");
$eq(ae_guess_ioc("Arc Club", "Bruxelles"), "", "no guess from a city");
$eq(ae_guess_ioc("Tir Belgique Liège"), "BEL", "guess BEL");
$a = ae_build(["ioc" => "lux", "family" => "Scholtes", "given" => "Nick", "sex" => "0", "clubName" => "Dudelange", "div" => "co", "cls" => "s1h"], ["LUX0001"]);
$eq([$a["licence"], $a["generated"], $a["clubCode"], $a["div"], $a["cls"]], ["LUX0002", true, "DUDELANGE", "CO", "S1H"], "build with unique number");
$b = ae_build(["ioc" => "BEL", "licence" => "b-12345", "family" => "Peeters", "given" => "An", "sex" => 1, "dob" => "1990-02-28"], []);
$eq([$b["licence"], $b["generated"], $b["sex"], $b["clubCode"]], ["B-12345", false, 1, ""], "build with real licence");
$throws(fn() => ae_build(["ioc" => "BEL", "licence" => "B-12345", "family" => "X", "given" => "Y"], ["B-12345"]), "licence taken");
$throws(fn() => ae_build(["ioc" => "BEL", "family" => "", "given" => "Y"], []), "name required");
$throws(fn() => ae_build(["ioc" => "BEL", "family" => "X", "given" => "Y", "dob" => "2001-02-30"], []), "bad date");
$r = ae_lookup_row($a);
$eq([$r["LueCode"], $r["LueIocCode"], $r["LueFamilyName"], $r["LueName"], $r["LueDefault"], $r["LueCtrlCode"], $r["LueCountry"], $r["LueDivision"]],
  ["LUX0002", "LUX", "Scholtes", "Nick", 1, null, "DUDELANGE", "CO"], "lookup row");
$eq(ae_lookup_row($b)["LueCtrlCode"], "1990-02-28", "birth date in lookup row");
echo $fails ? "$fails check(s) failed\n" : "all checks passed\n";
exit($fails ? 1 : 0);
' "$DIR/lib/etrangers.php"
