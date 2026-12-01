#!/usr/bin/env bash
# Copies Compet+'s greffe ledger (api/v1/features/greffe/Ledger.php) into this module, so the
# module computes exactly the same amounts as Compet+ and Quiver+ (zero shared code at run time:
# the module carries its own copy). Only the namespace changes.
#   tools/sync-ledger.sh <competplus-checkout>
set -euo pipefail
SRC="${1:?usage: tools/sync-ledger.sh <competplus-checkout>}/api/v1/features/greffe/Ledger.php"
DEST="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/lib/Ledger.php"
sed 's/^namespace Api\\V1\\Features\\Greffe;$/namespace CompetplusModules\\Greffe;/' "$SRC" > "$DEST"
grep -q '^namespace CompetplusModules\\Greffe;$' "$DEST" || { echo "namespace not rewritten" >&2; exit 1; }
echo "Wrote $DEST"
