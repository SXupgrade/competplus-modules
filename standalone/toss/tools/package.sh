#!/usr/bin/env bash
# Builds toss-<version>.zip for store.competplus.fr: a single root folder
# "toss/", without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('TOSS_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/toss"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/toss/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/toss/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/toss-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" toss)
echo "Wrote $ZIP"
