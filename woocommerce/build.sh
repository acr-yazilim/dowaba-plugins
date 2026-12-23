#!/usr/bin/env bash
# Builds the installable zip: dist/dowaba-ai-<version>.zip
#
#   bash build.sh            version from the plugin header
#   bash build.sh 0.4.0      used by the release workflow; must match the plugin header
#
# The folder inside the zip is the WordPress.org slug. WordPress.org needs folder = main file = text domain.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

SLUG="dowaba-ai-chatbot-for-woocommerce"
fail() { echo "ERROR: $*" >&2; exit 1; }

HEADER=$(sed -nE 's/^ \* Version:[[:space:]]+([0-9.]+).*/\1/p' "$SLUG.php")
CONSTANT=$(sed -nE "s/^define\('DOWABA_AI_VERSION', '([0-9.]+)'\);.*/\1/p" "$SLUG.php")
STABLE=$(sed -nE 's/^Stable tag:[[:space:]]+([0-9.]+).*/\1/p' readme.txt)
VERSION="${1:-$HEADER}"
[[ -n "$VERSION" && "$VERSION" == "$HEADER" && "$VERSION" == "$CONSTANT" && "$VERSION" == "$STABLE" ]] \
  || fail "versions differ: asked=$VERSION header=$HEADER constant=$CONSTANT readme=$STABLE"

# Only these files go into the zip. Tests, docker, marketing and build files stay out.
FILES=("$SLUG.php" uninstall.php readme.txt LICENSE includes admin assets languages)

while IFS= read -r -d '' file; do
  php -n -l "$file" > /dev/null || fail "syntax error in $file"
done < <(find "${FILES[@]}" -name '*.php' -print0)

WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
mkdir "$WORK/$SLUG"
cp -R "${FILES[@]}" "$WORK/$SLUG/"

OUT="$PWD/dist/dowaba-ai-$VERSION.zip"
mkdir -p dist
rm -f "$OUT"
(cd "$WORK" && zip -qrX "$OUT" "$SLUG" -x '*.DS_Store' '*/.*')

echo "Built $OUT ($(du -k "$OUT" | cut -f1) KB)"
unzip -Z1 "$OUT"
