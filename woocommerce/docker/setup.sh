#!/usr/bin/env bash
# Installs the local test store: WordPress, WooCommerce, Plugin Check and a few demo products.
# Safe to run again. Downloads are kept in docker/data/ (ignored by git).
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

WC_VERSION="${WC_VERSION:-11.4.1}"
PCP_VERSION="${PCP_VERSION:-2.2.0}"
DATA="data"; mkdir -p "$DATA"

# macOS has no `timeout`. A docker call that hangs must not block the script.
limit() { local s="$1"; shift; perl -e 'alarm shift; exec @ARGV' "$s" "$@"; }
wp() { limit 300 docker exec -u www-data dwb-woo-wordpress php /tmp/wp --path=/var/www/html "$@"; }

fetch() { [[ -s "$DATA/$1" ]] || { curl -fsSL -m 110 -o "$DATA/$1.part" "$2" && mv "$DATA/$1.part" "$DATA/$1"; }; }
fetch wp-cli.phar https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar &
fetch "woocommerce-$WC_VERSION.zip" "https://downloads.wordpress.org/plugin/woocommerce.$WC_VERSION.zip" &
fetch "plugin-check-$PCP_VERSION.zip" "https://downloads.wordpress.org/plugin/plugin-check.$PCP_VERSION.zip" &
limit 100 docker compose up -d &
wait

limit 20 docker cp "$DATA/wp-cli.phar" dwb-woo-wordpress:/tmp/wp
limit 30 docker cp "$DATA/woocommerce-$WC_VERSION.zip" dwb-woo-wordpress:/tmp/woocommerce.zip
limit 20 docker cp "$DATA/plugin-check-$PCP_VERSION.zip" dwb-woo-wordpress:/tmp/plugin-check.zip

for _ in $(seq 1 30); do
  limit 5 docker exec dwb-woo-wordpress test -f /var/www/html/wp-config.php && break
  sleep 1
done

if ! wp core is-installed 2>/dev/null; then
  # The admin password is random and is written only to docker/data/admin-password.txt.
  openssl rand -hex 12 > "$DATA/admin-password.txt"
  wp core install --url=http://localhost:8090 --title="DoWaba Test Store" --admin_user=admin \
     --admin_password="$(cat "$DATA/admin-password.txt")" --admin_email=admin@example.com --skip-email
fi
wp plugin is-installed woocommerce || wp plugin install /tmp/woocommerce.zip
wp plugin is-installed plugin-check || wp plugin install /tmp/plugin-check.zip
wp plugin activate woocommerce plugin-check
# One call for everything: each wp-cli start loads WordPress and WooCommerce again. test/seed.php sets the shop options.
# WooCommerce wants to open its own setup wizard in the first 30 seconds. In wp-cli this redirect ends the next
# "wp plugin ..." command without a message, so "plugin activate" would do nothing and still report success.
wp eval 'delete_transient("_wc_activation_redirect"); global $wp_rewrite; $wp_rewrite->set_permalink_structure("/%postname%/"); flush_rewrite_rules(false); echo "WordPress ", get_bloginfo("version"), ", WooCommerce ", WC_VERSION, "\n";'
