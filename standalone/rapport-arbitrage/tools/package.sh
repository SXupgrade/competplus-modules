#!/usr/bin/env bash
# Builds rapport-arbitrage-<version>.zip for store.competplus.fr: a single root folder "rapport-arbitrage/",
# without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('RAR_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/rapport-arbitrage"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/rapport-arbitrage/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/rapport-arbitrage/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/rapport-arbitrage-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" rapport-arbitrage)
echo "Wrote $ZIP"
