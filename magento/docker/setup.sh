#!/usr/bin/env bash
# Installs a test Magento with this module in containers. Needs only git and Docker; takes about 10 minutes.
#
#   bash docker/setup.sh                                  Magento 2.4.7 on http://localhost:8087
#   MAGENTO_VERSION=2.4.8 MYSQL_IMAGE=mysql:8.4 bash docker/setup.sh
#
# Only for tests. A second run keeps the shop and brings the module up to date.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

export MAGENTO_VERSION="${MAGENTO_VERSION:-2.4.7}"
export MAGENTO_DIR="${MAGENTO_DIR:-$HOME/magento-test-$MAGENTO_VERSION}"
web() { docker compose exec -T web "$@"; }

[[ -d "$MAGENTO_DIR/app" ]] || git clone --depth 1 -b "$MAGENTO_VERSION" https://github.com/magento/magento2.git "$MAGENTO_DIR"
docker compose up -d --build --wait

[[ -f "$MAGENTO_DIR/vendor/autoload.php" ]] || web env COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress

if [[ ! -f "$MAGENTO_DIR/app/etc/env.php" ]]; then
  web php bin/magento setup:install --base-url=http://localhost:8087/ --backend-frontname=admin --use-rewrites=1 \
    --db-host=mysql --db-name=magento --db-user=magento --db-password=magento \
    --search-engine=opensearch --opensearch-host=opensearch --opensearch-port=9200 --opensearch-enable-auth=0 \
    --language=en_US --currency=TRY --timezone=Europe/Istanbul \
    --admin-firstname=Test --admin-lastname=Admin --admin-user=admin --admin-email=admin@example.com \
    --admin-password="$(openssl rand -hex 12)A1"
fi
web php bin/magento module:enable Dowaba_AiConnector
web php bin/magento setup:upgrade
web php bin/magento setup:di:compile    # production shops do this too; it finds wrong constructors
web php bin/magento indexer:reindex     # without an index no product of a new shop can be bought
web chown -R www-data: var generated pub/static pub/media app/etc
echo "Ready: http://localhost:8087/dowaba_ai/manifest"
echo "Tests: python3 test/shop_test.py http://localhost:8087 dwb-mag-web"
