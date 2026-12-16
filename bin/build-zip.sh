#!/usr/bin/env bash
#
# Builds the installable plugin zip: build/free-shipping-excluder-<version>.zip
# Used by the release workflow and by the E2E tests (which install this zip),
# so what gets tested is exactly what gets released.
#
# Only runtime files are packaged. Add new runtime files/folders to FILES below.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

SLUG="free-shipping-excluder"
VERSION="$(grep -m1 -E '^[[:space:]*]*Version:' "$SLUG.php" | sed -E 's/.*Version:[[:space:]]*//; s/[[:space:]]*$//')"
FILES=( "$SLUG.php" readme.txt README.md includes assets )

rm -rf "build/$SLUG"
mkdir -p "build/$SLUG"
cp -R "${FILES[@]}" "build/$SLUG/"
find "build/$SLUG" -name '.*' -exec rm -rf {} +

ZIP="build/$SLUG-$VERSION.zip"
rm -f "$ZIP"
(cd build && zip -qr "$(basename "$ZIP")" "$SLUG")

echo "version=$VERSION"
echo "zip_name=$(basename "$ZIP")"
echo "zip_path=$ZIP"
