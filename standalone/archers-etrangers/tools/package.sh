#!/usr/bin/env bash
# Builds archers-etrangers-<version>.zip for store.competplus.fr: a single root folder
# "archers-etrangers/", without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('AE_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/archers-etrangers"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/archers-etrangers/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/archers-etrangers/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/archers-etrangers-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" archers-etrangers)
echo "Wrote $ZIP"
