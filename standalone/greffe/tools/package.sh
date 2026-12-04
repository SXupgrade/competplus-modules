#!/usr/bin/env bash
# Builds greffe-<version>.zip for store.competplus.fr: a single root folder "greffe/",
# without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('GRF_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/greffe"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/greffe/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/greffe/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/greffe-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" greffe)
echo "Wrote $ZIP"
