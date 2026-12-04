#!/usr/bin/env bash
# Builds check-scorecard-<version>.zip for store.competplus.fr: a single root folder
# "check-scorecard/", without tools/ nor tests/.
#   tools/package.sh [output-dir]
set -euo pipefail
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$SRC/..}"
VERSION="$(grep -oP "define\('CSC_VERSION', '\K[^']+" "$SRC/VERSION.php")"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/check-scorecard"
rsync -a --exclude 'tools/' --exclude 'tests/' --exclude 'README.md' "$SRC/" "$STAGE/check-scorecard/"
cp "$SRC/../../LICENSE" "$SRC/../../NOTICE" "$STAGE/check-scorecard/"  # Apache-2.0: the license travels with the module
ZIP="$OUT/check-scorecard-$VERSION.zip"; rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" check-scorecard)
echo "Wrote $ZIP"
