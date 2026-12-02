#!/bin/sh
# Builds dist/blokbay-paymenter-<version>.zip with the Blokbay folder at the root: extract it into extensions/Gateways/.
set -e
cd "$(dirname "$0")"
VERSION=$(sed -n "s/.*version: '\([0-9.]*\)'.*/\1/p" Blokbay/Blokbay.php)
cp README.md LICENSE Blokbay/
mkdir -p dist
OUT="dist/blokbay-paymenter-$VERSION.zip"
rm -f "$OUT"
TZ=UTC find Blokbay -type f -exec touch -t 202612020000 {} +
find Blokbay -type f | LC_ALL=C sort | TZ=UTC zip -X -q "$OUT" -@
rm -f Blokbay/README.md Blokbay/LICENSE
shasum -a 256 "$OUT"
