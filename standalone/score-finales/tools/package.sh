#!/usr/bin/env bash
# Builds score-finales-<version>.zip for store.competplus.fr: a single root folder
# "score-finales/", without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('SF_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/score-finales"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/score-finales/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/score-finales/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/score-finales-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" score-finales)
echo "Wrote $ZIP"
