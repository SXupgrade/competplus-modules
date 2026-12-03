#!/usr/bin/env bash
# Syntax checks (php -l, node --check) and the rules that need no database: which stored rows
# make an archer refuse (canonical, legacy, global), and the anonymising of Ianseo's print data
# (rows with an id, rows recognised by name and licence, teams, medallists, alphabetical regroup).
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in "$DIR"/*.php "$DIR"/lib/*.php; do php -l "$f" >/dev/null; done
node --check "$DIR/assets/rgpd.js"
php -r '
require $argv[1];
$fails = 0;
$eq = function ($got, $want, $what) use (&$fails) {
  if ($got !== $want) { $fails++; echo "FAIL $what: ", var_export($got, true), " != ", var_export($want, true), "\n"; }
};
$row = fn($p, $t, $v) => ["MpParameter" => $p, "MpTournament" => $t, "MpValue" => $v];
$eq(rg_resolve([$row("gdpr.optout.5", 7, "1"), $row("gdpr.optout.6", 7, "0"), $row("gdpr.optout.8", 9, "1")], 7), [5 => true], "canonical rows of this competition only");
$eq(rg_resolve([$row("optout.5", 0, "1"), $row("optout.6", 7, "1"), $row("optout.9", 3, "1")], 7), [5 => true, 6 => true], "legacy rows, global and of this competition");
$eq(rg_resolve([$row("optout.5", 0, "1"), $row("gdpr.optout.5", 7, "0")], 7), [], "canonical 0 wins over legacy 1");
$eq(rg_resolve([$row("optout.5", 0, "0"), $row("gdpr.optout.5", 7, "1")], 7), [5 => true], "canonical 1 wins over legacy 0");
$eq(rg_resolve([$row("gdpr.optout.x", 7, "1"), $row("optout.", 0, "1")], 7), [], "malformed keys ignored");

$ctx = rg_context([
  ["id" => 10, "family" => "Martin", "given" => "Léa", "licence" => "0123456A", "refuses" => true],
  ["id" => 11, "family" => "Durand", "given" => "Paul", "licence" => "999999", "refuses" => true],
  ["id" => 12, "family" => "Petit", "given" => "Jean", "licence" => "1", "refuses" => false],
]);
$eq(array_keys($ctx["ids"]), [10, 11], "context ids");
// ranking rows carry the id
$rank = ["sections" => ["X" => ["items" => [
  ["id" => 10, "bib" => "0123456A", "athlete" => "MARTIN Léa", "familyname" => "Martin", "familynameUpper" => "MARTIN", "givenname" => "Léa", "birthdate" => "2001-01-01", "countryName" => "Club A", "score" => 550, "rank" => 1],
  ["id" => 12, "bib" => "1", "athlete" => "PETIT Jean", "familyname" => "Petit", "givenname" => "Jean", "countryName" => "Club B", "rank" => 2],
]]]];
$n = 0; $r = rg_redact($rank, $ctx, $n);
$a = $r["sections"]["X"]["items"][0];
$eq([$a["athlete"], $a["familyname"], $a["familynameUpper"], $a["givenname"], $a["bib"], $a["birthdate"], $a["countryName"], $a["score"], $a["rank"]],
  ["Archer #10", "Archer #10", "Archer #10", "", "", "", "Club A", 550, 1], "ranking row anonymised, club and score kept");
$eq($r["sections"]["X"]["items"][1]["athlete"], "PETIT Jean", "other archer untouched");
$eq($n, 1, "one hit");
// an id that is not in the list is trusted: a homonym with another id stays
$homo = ["id" => 99, "athlete" => "MARTIN Léa", "familyname" => "Martin", "givenname" => "Léa", "bib" => "0123456A"];
$eq(rg_redact($homo, $ctx)["athlete"], "MARTIN Léa", "row with another id kept");
// lists carry no id: name (either order) + licence when both have one
$list = (object)["Data" => ["Fields" => ["Athlete" => "Athlete", "Bib" => "Licence"], "Items" => [
  "D" => [(object)["Bib" => "999999", "Athlete" => "DURAND Paul", "DOB" => "1 Jan 1990", "Nation" => "Club C", "FirstLetter" => "D"],
          (object)["Bib" => "999999", "Athlete" => "DURAND Pierre", "DOB" => "", "Nation" => "Club C", "FirstLetter" => "D"]],
  "M" => [(object)["Bib" => "0123456A", "Athlete" => "Léa MARTIN", "DOB" => "x", "Nation" => "Club A", "FirstLetter" => "M"],
          (object)["Bib" => "7777777Z", "Athlete" => "MARTIN Léa", "DOB" => "y", "Nation" => "Club Z", "FirstLetter" => "M"]],
]]];
$l = rg_reorder("alpha", rg_redact($list, $ctx));
$eq($l->Data["Fields"]["Athlete"], "Athlete", "field labels untouched");
$eq(array_keys($l->Data["Items"]), ["D", "M", "#"], "hidden archers regrouped under #");
$eq(array_map(fn($o) => $o->Athlete, $l->Data["Items"]["#"]), ["Archer #10", "Archer #11"], "hidden rows sorted");
$eq([$l->Data["Items"]["#"][1]->Bib, $l->Data["Items"]["#"][1]->DOB, $l->Data["Items"]["#"][1]->Nation, $l->Data["Items"]["#"][1]->FirstLetter], ["", "", "Club C", "#"], "list row anonymised");
$eq($l->Data["Items"]["D"][0]->Athlete, "DURAND Pierre", "same licence, other name kept");
$eq($l->Data["Items"]["M"][0]->Athlete, "MARTIN Léa", "same name, other licence kept");
// medallists: bib, familyName, name (given)
$med = ["events" => ["E" => ["Gold" => [["countryName" => "Club A", "athletes" => [["bib" => "0123456A", "familyName" => "MARTIN", "name" => "Léa", "athlete" => "MARTIN Léa", "birthdate" => "2001", "country" => "Club A"]]]]]]];
$m = rg_redact($med, $ctx)["events"]["E"]["Gold"][0];
$eq([$m["countryName"], $m["athletes"][0]["athlete"], $m["athletes"][0]["familyName"], $m["athletes"][0]["name"], $m["athletes"][0]["bib"], $m["athletes"][0]["country"]],
  ["Club A", "Archer #10", "Archer #10", "", "", "Club A"], "medallist anonymised, team kept");
// teams: the team row (id = team, name = club) is not a person
$team = ["items" => [["id" => 10, "name" => "Club A", "countryName" => "Club A", "athletes" => [["id" => 11, "athlete" => "DURAND Paul", "familyname" => "Durand", "givenname" => "Paul"]]]]];
$t = rg_redact($team, $ctx)["items"][0];
$eq([$t["name"], $t["athletes"][0]["athlete"]], ["Club A", "Archer #11"], "team kept, member anonymised");
$eq(rg_redact($rank, rg_context([])), $rank, "nobody refuses: data unchanged");
echo $fails ? "$fails check(s) failed\n" : "all checks passed\n";
exit($fails ? 1 : 0);
' "$DIR/lib/rgpd.php"
