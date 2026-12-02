#!/usr/bin/env bash
# Syntax checks of every PHP and JS file of the module (php -l, node --check).
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in "$DIR"/*.php "$DIR"/lib/*.php; do php -l "$f" >/dev/null; done
node --check "$DIR/assets/resultanseo.js"
echo "OK"
