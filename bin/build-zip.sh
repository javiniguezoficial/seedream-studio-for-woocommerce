#!/usr/bin/env bash
# Builds dist/seedream-studio-for-woocommerce-<version>.zip with production files only.
# Usage: bin/build-zip.sh
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SLUG="seedream-studio-for-woocommerce"
VERSION="$(sed -n 's/^ \* Version: *//p' "$ROOT/$SLUG.php" | head -1 | tr -d '[:space:]')"
DIST="$ROOT/dist"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

[ -n "$VERSION" ] || { echo "Could not read version"; exit 1; }

# Production allow-list.
FILES=(
  "$SLUG.php"
  uninstall.php
  readme.txt
  LICENSE
  CHANGELOG.md
  SECURITY.md
  includes
  admin
  languages
)

mkdir -p "$STAGE/$SLUG" "$DIST"
for f in "${FILES[@]}"; do
  cp -R "$ROOT/$f" "$STAGE/$SLUG/"
done

# Remove junk that must never ship.
find "$STAGE/$SLUG" \( -name '.DS_Store' -o -name '*.log' -o -name '.env*' -o -name '*.local' \) -delete

# Secret scan: fail the build if anything resembling a credential is present.
if grep -RInE '(BEGIN (RSA|EC|OPENSSH) PRIVATE KEY|AKIA[0-9A-Z]{16}|define\(\s*.SEEDREAM_STUDIO_API_KEY.\s*,\s*.[^'"'"'"]{8,})' "$STAGE/$SLUG"; then
  echo "Possible secret found. Aborting."; exit 1
fi

ZIP="$DIST/$SLUG-$VERSION.zip"
rm -f "$ZIP"
( cd "$STAGE" && zip -rqX "$ZIP" "$SLUG" )
( cd "$DIST" && shasum -a 256 "$(basename "$ZIP")" > "$(basename "$ZIP").sha256" )

echo "Built $ZIP"
unzip -l "$ZIP" | tail -1
