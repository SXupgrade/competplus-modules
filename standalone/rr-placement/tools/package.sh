#!/usr/bin/env bash
# Builds rr-placement-<version>.zip for store.competplus.fr: a single root folder "rr-placement/",
# without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('RRP_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/rr-placement"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/rr-placement/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/rr-placement/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/rr-placement-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" rr-placement)
echo "Wrote $ZIP"
