#!/usr/bin/env bash
# Builds the ZIP for the PrestaShop Marketplace:  ./build.sh
#
# Marketplace rules: the ZIP is called dowaba_ai.zip (module name, no version number) and contains
# exactly one folder "dowaba_ai". Every upload needs a new version number in src/dowaba_ai/dowaba_ai.php.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

MAIN=src/dowaba_ai/dowaba_ai.php
VERSION="$(sed -n "s/.*this->version = '\([0-9.]*\)'.*/\1/p" "$MAIN")"
[ -n "$VERSION" ] || { echo "ERROR: version not found in $MAIN" >&2; exit 1; }
echo "DoWaba AI for PrestaShop $VERSION"

# -n: do not load php.ini, a warning of an extension is not an error of this module.
echo "1. PHP syntax"
find src i18n test -name '*.php' -print0 | while IFS= read -r -d '' file; do
  php -n -l "$file" > /dev/null || exit 1
done

echo "2. Translations"
php -n i18n/build.php --check

echo "3. Unit tests"
php -n test/unit_test.php

echo "4. Package rules"
fail() { echo "ERROR: $1" >&2; exit 1; }
grep -q "## \[$VERSION\]" CHANGELOG.md || fail "CHANGELOG.md has no entry for $VERSION"
[ -f "src/dowaba_ai/upgrade/upgrade-$VERSION.php" ] || echo "   note: no upgrade script for $VERSION (needed only when tables or settings change)"
# The Marketplace wants config.xml in the ZIP. PrestaShop shows its texts before the module is installed.
for text in "<version><![CDATA[$VERSION]]>" "$(sed -n "s/.*this->displayName = \$this->l('\(.*\)');/\1/p" "$MAIN")" "$(sed -n "s/.*this->description = \$this->l('\(.*\)');/\1/p" "$MAIN")"; do
  [ -n "$text" ] && grep -qF "$text" src/dowaba_ai/config.xml || fail "config.xml differs from $MAIN: $text"
done
find src/dowaba_ai -type d | while read -r folder; do
  [ -f "$folder/index.php" ] || fail "$folder has no index.php"
done
# The manual is public. It must never contain a password or a test account.
for manual in src/dowaba_ai/docs/*.pdf; do
  if command -v pdftotext > /dev/null && pdftotext "$manual" - | grep -qiE 'password:|reviewer@|-reviewer'; then fail "$manual contains a test account"; fi
done

OUT="dist/dowaba_ai-$VERSION/dowaba_ai.zip"
mkdir -p "$(dirname "$OUT")"
rm -f "$OUT"
# The manual has two names: the Marketplace wants readme_en.pdf, the older name stays out of the ZIP.
(cd src && zip -qrX "../$OUT" dowaba_ai -x '*.DS_Store' '*/DoWaba_AI_PrestaShop_Integration_Guide.pdf')
echo "5. $OUT ($(du -k "$OUT" | cut -f1) KB, $(unzip -Z1 "$OUT" | grep -vc '/$') files)"
