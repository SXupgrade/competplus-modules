#!/usr/bin/env bash
# Builds smart-planning-<version>.zip for store.competplus.fr: a single root folder
# "smart-planning/", without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('SP_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/smart-planning"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/smart-planning/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/smart-planning/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/smart-planning-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" smart-planning)
echo "Wrote $ZIP"
