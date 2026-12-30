#!/usr/bin/env bash
# Installs the built ZIP in the test shops and runs all tests. Exit code 1 when a test fails.
#
#   ./test/run.sh            every shop of docker/docker-compose.yml that is running, all at the same time
#   ./test/run.sh 82         only this shop: 178, 82 or 92. Use it when the computer has little free memory.
#
# In a shop without the module, the update from the released version 0.2.9 (git tag) is tested first. Not in 9.2.
# SHOTS=<folder> keeps the screenshots of the module page.
# WAIT_SECONDS=300 is for a busy computer: how long the screen test waits for a page (normally 90).
set -uo pipefail
cd "$(dirname "$0")/.."

ZIP="$(ls -t dist/dowaba_ai-*/dowaba_ai.zip | head -1)"
OLD_ZIP="$(mktemp -d)/dowaba_ai.zip"
git -C "$(git rev-parse --show-toplevel)" archive --format=zip -o "$OLD_ZIP" prestashop-v0.2.9:prestashop/src dowaba_ai || exit 1
export SHOTS="${SHOTS:-$(mktemp -d)}"
export ADMIN_PASSWORD="${ADMIN_PASSWORD:-dowaba-local-test}"
echo "ZIP: $ZIP, screenshots: $SHOTS"

php -n test/unit_test.php || exit 1

one_shop() { # container, port, admin folder, language
  # The first page of a new shop can take minutes on a busy computer; PHP would stop it after 30 seconds.
  docker exec "$1" sh -c 'printf "max_execution_time=300\nmemory_limit=1G\n" > /usr/local/etc/php/conf.d/zz-test.ini; apache2ctl graceful' 2> /dev/null
  # PrestaShop 9.2 refuses 0.2.9 (it declares "up to 9.1.99"), so there is no such update to test in that shop.
  if [ "$1" != dwb-ps-92 ] && ! docker exec "$1" test -d modules/dowaba_ai; then
    python3 test/upgrade_test.py "http://localhost:$2/$3" "$4" "$1" "${1/dwb-ps-/ps_}" "$OLD_ZIP" "$ZIP" || return 1
  fi
  # A run that was stopped in the middle leaves its connection, its server and its second shop behind.
  docker exec "$1" rm -f config/defines_custom.inc.php
  docker exec dwb-ps-db mariadb -uroot -ptest "${1/dwb-ps-/ps_}" -e "
    UPDATE ps_configuration SET value = '' WHERE name IN ('DOWABA_AI_SCREEN', 'DOWABA_AI_API_KEY_HASH', 'DOWABA_AI_API_KEY_NEXT', 'DOWABA_AI_API_KEY_PREFIX', 'DOWABA_AI_API_KEY_LAST_USED');
    UPDATE ps_configuration SET value = '1' WHERE name = 'PS_SHOP_ENABLE';
    DELETE FROM ps_configuration WHERE name = 'PS_MULTISHOP_FEATURE_ACTIVE';
    DELETE FROM ps_shop_url WHERE id_shop > 1; DELETE FROM ps_shop WHERE id_shop > 1;
    UPDATE ps_product_shop SET active = active - 10 WHERE active >= 10;" || return 1
  python3 test/admin_test.py "http://localhost:$2/$3" "$4" "$SHOTS" "$ZIP" \
    && python3 test/screen_test.py "http://localhost:$2/$3" "$4" "$1" "$SHOTS" \
    && python3 test/shop_test.py "http://localhost:$2" "$1"
}

running="$(docker ps --format '{{.Names}}')"
jobs_list=()
start() { # short name, port, admin folder, language
  [ -n "$ONLY" ] && [ "$ONLY" != "$1" ] && return
  grep -qx "dwb-ps-$1" <<< "$running" || { echo "dwb-ps-$1 is not running, skipped"; return; }
  one_shop "dwb-ps-$1" "$2" "$3" "$4" & jobs_list+=($!)
}
ONLY="${1:-}"
start 178 8178 admin-dowaba es
start 82 8091 admin-dowaba it
start 92 8192 admin-dev fr
[ ${#jobs_list[@]} -gt 0 ] || { echo "No test shop is running, see docker/docker-compose.yml"; exit 1; }

result=0
for job in "${jobs_list[@]}"; do wait "$job" || result=1; done
[ $result = 0 ] && echo "ALL TESTS PASSED" || echo "SOME TESTS FAILED"
exit $result
