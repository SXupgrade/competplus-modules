#!/usr/bin/env bash
# Fails when lib/Ledger.php has drifted from Compet+'s api/v1/features/greffe/Ledger.php
# (namespace line excepted). Fix: tools/sync-ledger.sh <competplus-checkout>.
#   tests/check-ledger.sh <competplus-checkout>
set -euo pipefail
SRC="${1:?usage: tests/check-ledger.sh <competplus-checkout>}/api/v1/features/greffe/Ledger.php"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/lib/Ledger.php"
if diff <(grep -v '^namespace ' "$SRC") <(grep -v '^namespace ' "$HERE") >/dev/null; then
  echo "lib/Ledger.php = Compet+ Ledger.php"
else
  echo "lib/Ledger.php differs from Compet+: run tools/sync-ledger.sh" >&2
  exit 1
fi
