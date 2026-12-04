#!/usr/bin/env bash
# Builds smart-fop-<version>.zip for store.competplus.fr: a single root folder
# "smart-fop/", without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('FP_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/smart-fop"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/smart-fop/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/smart-fop/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/smart-fop-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" smart-fop)
echo "Wrote $ZIP"
