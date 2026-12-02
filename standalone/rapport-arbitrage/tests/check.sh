#!/usr/bin/env bash
# Syntax checks (php -l, node --check) and a consistency check of the FFTA form (lib/schema.php):
# unique ids that fit FinalReportQ.FrqId (5 characters, starting with F), every question under a
# section, choices given for choice questions.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in "$DIR"/*.php "$DIR"/lib/*.php; do php -l "$f" >/dev/null; done
node --check "$DIR/assets/rapport.js"
php -r '
require $argv[1];
$seen = []; $section = null; $err = [];
foreach (rar_schema() as $q) {
    if (isset($seen[strtolower($q["id"])])) $err[] = "id en double : " . $q["id"];
    $seen[strtolower($q["id"])] = true;
    if (!preg_match("/^F[A-Z](\\d\\d)?$/", $q["id"])) $err[] = "id invalide : " . $q["id"];
    if ($q["type"] === -1) { $section = $q; continue; }
    if (!$section || strpos($q["id"], $section["id"]) !== 0) $err[] = "hors section : " . $q["id"];
    if (($q["status"] & $section["status"]) !== $q["status"]) $err[] = "statut hors section : " . $q["id"];
    if (in_array($q["type"], [3, 4], true) && strpos($q["options"], "|") === false) $err[] = "choix manquants : " . $q["id"];
    if (mb_strlen($q["question"]) > 250) $err[] = "libellé trop long : " . $q["id"];
}
foreach (["target", "field", "run"] as $f) printf("%s : %d questions\n", $f, count(array_filter(rar_questions($f), fn($q) => $q["type"] >= 0)));
if ($err) { fwrite(STDERR, implode("\n", $err) . "\n"); exit(1); }
' "$DIR/lib/schema.php"
echo "OK"
