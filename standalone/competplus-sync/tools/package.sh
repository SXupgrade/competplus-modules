#!/usr/bin/env bash
# Builds competplus-sync-<version>.zip for store.competplus.fr: a single root folder "competplus-sync/",
# without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('CS_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/competplus-sync"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/competplus-sync/"
ZIP="$OUT/competplus-sync-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" competplus-sync)
echo "Wrote $ZIP"
