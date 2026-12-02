#!/usr/bin/env bash
# Syntax checks, and every preset checked for readability (WCAG contrast) and for a CSS that builds.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in "$DIR"/*.php "$DIR"/lib/*.php; do php -l "$f" >/dev/null; done
node --check "$DIR/assets/apparence.js"
php -r '
require $argv[1];
$err = [];
foreach (app_presets() as $id => $p) {
    $c = $p["colors"];
    foreach ([["text","bg",4.5],["text","surface",4.5],["onPrimary","primary",4.5],["primary","surface",3],["primary","header",3]] as [$a,$b,$min]) {
        $r = app_contrast($c[$a], $c[$b]);
        if ($r < $min) $err[] = sprintf("%s : %s/%s %.2f < %s", $id, $a, $b, $r, $min);
    }
    $css = app_css(["preset" => $id]);
    if ($id !== "classic" && strpos($css, ":root{") !== 0) $err[] = "$id : CSS invalide";
    printf("%-11s %5d octets de CSS\n", $id, strlen($css));
}
if (app_clean(["preset" => "custom", "colors" => ["bg" => "red"]]) !== null) $err[] = "couleur invalide acceptée";
if ($err) { fwrite(STDERR, implode("\n", $err) . "\n"); exit(1); }
' "$DIR/lib/theme.php"
echo "OK"
