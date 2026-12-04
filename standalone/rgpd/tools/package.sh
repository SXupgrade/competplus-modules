#!/usr/bin/env bash
# Builds rgpd-<version>.zip for store.competplus.fr: a single root folder
# "rgpd/", without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('RG_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/rgpd"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/rgpd/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/rgpd/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/rgpd-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" rgpd)
echo "Wrote $ZIP"
