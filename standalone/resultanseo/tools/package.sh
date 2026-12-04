#!/usr/bin/env bash
# Builds resultanseo-<version>.zip for store.competplus.fr: a single root folder "resultanseo/",
# without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('RA_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/resultanseo"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/resultanseo/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/resultanseo/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/resultanseo-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" resultanseo)
echo "Wrote $ZIP"
