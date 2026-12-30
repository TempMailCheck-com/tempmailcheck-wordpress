#!/bin/sh
# Lints every PHP file and builds dist/tempmailcheck-<version>.zip with a top-level tempmailcheck/ folder.
set -eu
PKG=$(cd "$(dirname "$0")/.." && pwd)
cd "$PKG"
VERSION=$(sed -n 's/^ \* Version: *//p' tempmailcheck/tempmailcheck.php)
STABLE=$(sed -n 's/^Stable tag: *//p' tempmailcheck/readme.txt)
[ "$VERSION" = "$STABLE" ] || { echo "Version $VERSION does not match Stable tag $STABLE" >&2; exit 1; }
find tempmailcheck -name '*.php' -exec php -l {} \; | grep -v '^No syntax errors' && exit 1
mkdir -p dist
rm -f "dist/tempmailcheck-$VERSION.zip"
zip -qr -X "dist/tempmailcheck-$VERSION.zip" tempmailcheck -x '*.DS_Store' -x '*/.*'
unzip -l "dist/tempmailcheck-$VERSION.zip"
