#!/usr/bin/env bash
# Run this after you change a text in the plugin:
#   1. rebuilds the template (.pot) from the PHP files
#   2. adds the new texts to every .po file; translate the empty ones by hand
#   3. compiles .po to .mo, the file that WordPress reads
# Needs gettext (brew install gettext) and docker/data/wp-cli.phar (docker/setup.sh downloads it).
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

DOMAIN="dowaba-ai-chatbot-for-woocommerce"
php -n -d memory_limit=512M docker/data/wp-cli.phar i18n make-pot . "languages/$DOMAIN.pot" --domain="$DOMAIN" --slug="$DOMAIN" \
  --exclude=test,docker,dist,marketing --headers='{"Report-Msgid-Bugs-To":"https://github.com/acr-yazilim/dowaba-plugins/issues"}'

for po in languages/*.po; do
  msgmerge --quiet --update --backup=none --no-fuzzy-matching --no-wrap "$po" "languages/$DOMAIN.pot"
  msgfmt --check --statistics -o "${po%.po}.mo" "$po"
done
