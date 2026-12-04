#!/usr/bin/env bash
# Builds apparence-<version>.zip for store.competplus.fr: a single root folder "apparence/",
# without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('APP_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/apparence"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/apparence/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/apparence/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/apparence-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" apparence)
echo "Wrote $ZIP"
