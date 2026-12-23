#!/usr/bin/env bash
# All tests. First: bash docker/setup.sh
#   static      limits of WordPress.org, versions, translations, content of the zip
#   plugincheck the official Plugin Check (the same tool that WordPress.org runs)
#   current     newest WordPress + WooCommerce: the 10 functions, then real HTTP calls
#   oldest      WordPress 6.5 + WooCommerce 9.0: update from 0.3.1, the 10 functions, delete
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
source test/lib.sh

SITE=/var/www/html
OUT=$(mktemp -d)
trap 'rm -rf "$OUT"' EXIT

bash build.sh > /dev/null
VERSION=$(sed -nE 's/^Stable tag:[[:space:]]+([0-9.]+).*/\1/p' readme.txt)
unzip -q "dist/dowaba-ai-$VERSION.zip" -d "$OUT/zip"
limit 20 docker exec "$BOX" rm -rf "$SITE/wp-content/plugins/$SLUG" /tmp/dowaba-test "$SITE/wp-content/debug.log"
limit 20 docker cp -q "$OUT/zip/$SLUG" "$BOX:$SITE/wp-content/plugins/$SLUG"
limit 20 docker cp -q test "$BOX:/tmp/dowaba-test"
limit 20 docker exec "$BOX" chown -R www-data:www-data "$SITE/wp-content/plugins/$SLUG"
wp "$SITE" plugin activate "$SLUG" > "$OUT/activate.log" 2>&1 || true
# Never test without the plugin: Plugin Check would also accept an inactive one.
if [[ "$(wp "$SITE" option get active_plugins --format=json 2>/dev/null)" != *"$SLUG"* ]]; then
  echo "The plugin is not active:"; cat "$OUT/activate.log"; exit 1
fi

plugincheck() {
  local result code=0
  result=$(wp "$SITE" plugin check "$SLUG" --include-experimental --require="$SITE/wp-content/plugins/plugin-check/cli.php" --format=csv 2>&1) || code=$?
  echo "$result"
  echo "exit code $code"
  [[ "$result" == *"No errors found"* ]]
}
current() {
  functional "$SITE" || return 1
  limit 20 docker exec "$BOX" cat /tmp/seed-html.json > "$OUT/seed.json"
  SEED="$OUT/seed.json" ADMIN_PASSWORD="$(cat docker/data/admin-password.txt)" node --test test/http.test.mjs || return 1
  # The plugin must not write a single PHP message.
  ! limit 20 docker exec "$BOX" sh -c "grep -i dowaba $SITE/wp-content/debug.log | grep -E 'PHP (Fatal|Warning|Notice|Deprecated)'"
}

static() { node --test test/static.test.mjs; }
oldest() { bash test/oldest.sh; }

# One after the other: each part starts a full WordPress, and together they fill the memory of the machine.
status=0
for name in static plugincheck current oldest; do
  if "$name" > "$OUT/$name.log" 2>&1; then echo "== $name: passed"; else echo "== $name: FAILED"; status=1; fi
  grep -vE '^ +(---|\.\.\.|duration_ms.*|type:.*)$' "$OUT/$name.log" || true
done
exit $status
