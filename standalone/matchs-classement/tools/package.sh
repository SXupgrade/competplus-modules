#!/usr/bin/env bash
# Builds matchs-classement-<version>.zip for store.competplus.fr: a single root folder
# "matchs-classement/", without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('MC_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/matchs-classement"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/matchs-classement/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/matchs-classement/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/matchs-classement-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" matchs-classement)
echo "Wrote $ZIP"
