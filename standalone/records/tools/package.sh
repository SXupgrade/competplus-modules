#!/usr/bin/env bash
# Builds records-<version>.zip for store.competplus.fr: a single root folder
# "records/", without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('REC_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/records"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/records/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/records/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/records-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" records)
echo "Wrote $ZIP"
