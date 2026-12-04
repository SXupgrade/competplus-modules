#!/usr/bin/env bash
# Builds earchery-<version>.zip for store.competplus.fr: a single root folder
# "earchery/", without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('EAR_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/earchery"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/earchery/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/earchery/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/earchery-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" earchery)
echo "Wrote $ZIP"
