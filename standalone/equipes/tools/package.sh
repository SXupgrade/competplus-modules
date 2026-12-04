#!/usr/bin/env bash
# Builds equipes-<version>.zip for store.competplus.fr: a single root folder "equipes/",
# without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('EQ_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/equipes"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/equipes/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/equipes/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/equipes-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" equipes)
echo "Wrote $ZIP"
