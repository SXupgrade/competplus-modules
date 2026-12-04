#!/usr/bin/env bash
# Builds planif-finales-<version>.zip for store.competplus.fr: a single root folder
# "planif-finales/", without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('PF_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/planif-finales"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/planif-finales/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/planif-finales/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/planif-finales-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" planif-finales)
echo "Wrote $ZIP"
