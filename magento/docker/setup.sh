#!/usr/bin/env bash
# Installs a test Magento with this module in containers. Needs only git and Docker; takes about 10 minutes.
#
#   bash docker/setup.sh                                  Magento 2.4.7 on http://localhost:8087
#   MAGENTO_VERSION=2.4.8 MYSQL_IMAGE=mysql:8.4 bash docker/setup.sh
#   INVENTORY_VERSION=1.2.7 bash docker/setup.sh          with the modules for several stocks (MSI); 1.2.8 for Magento 2.4.8
#
# A second shop next to the first one: SHOP_NAME=dwb-mag2 SHOP_PORT=8088 MYSQL_PORT=3310 OPENSEARCH_PORT=9202
#
# Only for tests. A second run keeps the shop and brings the module up to date.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

export MAGENTO_VERSION="${MAGENTO_VERSION:-2.4.7}"
export MAGENTO_DIR="${MAGENTO_DIR:-$HOME/magento-test-$MAGENTO_VERSION}"
export SHOP_NAME="${SHOP_NAME:-dwb-mag}" SHOP_PORT="${SHOP_PORT:-8087}"
export COMPOSE_PROJECT_NAME="$SHOP_NAME"
URL="http://localhost:$SHOP_PORT"
web() { docker compose exec -T web "$@"; }

[[ -d "$MAGENTO_DIR/app" ]] || git clone --depth 1 -b "$MAGENTO_VERSION" https://github.com/magento/magento2.git "$MAGENTO_DIR"
# The public Magento source has no MSI modules. Shops that are installed with Composer have them.
if [[ -n "${INVENTORY_VERSION:-}" && ! -d "$MAGENTO_DIR/app/code/Magento/InventorySalesApi" ]]; then
  git clone --depth 1 -b "$INVENTORY_VERSION" https://github.com/magento/inventory.git "$MAGENTO_DIR/var/inventory"
  mv "$MAGENTO_DIR"/var/inventory/Inventory* "$MAGENTO_DIR/app/code/Magento/"
  rm -rf "$MAGENTO_DIR/var/inventory"
fi
docker compose up -d --build --wait

[[ -f "$MAGENTO_DIR/vendor/autoload.php" ]] || web env COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress

if [[ ! -f "$MAGENTO_DIR/app/etc/env.php" ]]; then
  web php bin/magento setup:install --base-url="$URL/" --backend-frontname=admin --use-rewrites=1 \
    --db-host=mysql --db-name=magento --db-user=magento --db-password=magento \
    --search-engine=opensearch --opensearch-host=opensearch --opensearch-port=9200 --opensearch-enable-auth=0 \
    --language=en_US --currency=TRY --timezone=Europe/Istanbul \
    --admin-firstname=Test --admin-lastname=Admin --admin-user=admin --admin-email=admin@example.com \
    --admin-password="$(openssl rand -hex 12)A1"
fi
web php bin/magento module:enable Dowaba_AiConnector
if [[ -n "${INVENTORY_VERSION:-}" ]]; then
  web sh -c 'php bin/magento module:enable $(ls app/code/Magento | grep ^Inventory | sed s/^/Magento_/)'
fi
web php bin/magento setup:upgrade
web php bin/magento setup:di:compile    # production shops do this too; it finds wrong constructors
web chown -R www-data: var generated pub/static pub/media app/etc
echo "Ready: $URL/dowaba_ai/manifest"
echo "Tests: python3 test/shop_test.py $URL $SHOP_NAME-web"
