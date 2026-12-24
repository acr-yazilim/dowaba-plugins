#!/usr/bin/env bash
# The oldest supported versions, WordPress 6.5 + WooCommerce 9.0, in the folder /oldest of the test store.
#   1. update from the old plugin 0.3.1 (folder "dowaba-ai") without a crash
#   2. the 10 functions
#   3. deleting the plugin removes its data and keeps the orders
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
source test/lib.sh

SITE=/var/www/html/oldest
DATA=docker/data
fail() { echo "FAILED  $*"; exit 1; }

fetch() { [[ -s "$DATA/$1" ]] || { curl -fsSL -m 110 -o "$DATA/$1.part" "$2" && mv "$DATA/$1.part" "$DATA/$1"; }; }
fetch wordpress-6.5.zip https://downloads.wordpress.org/release/wordpress-6.5.5-no-content.zip &
fetch woocommerce-9.0.2.zip https://downloads.wordpress.org/plugin/woocommerce.9.0.2.zip &
fetch dowaba-ai-0.3.1.zip https://github.com/acr-yazilim/dowaba-plugins/releases/download/woocommerce-v0.3.1/dowaba-ai-0.3.1.zip &
wait

if ! wp "$SITE" core is-installed 2>/dev/null; then
  for file in wordpress-6.5 woocommerce-9.0.2 dowaba-ai-0.3.1; do limit 30 docker cp -q "$DATA/$file.zip" "$BOX:/tmp/$file.zip"; done
  limit 60 docker exec "$BOX" rm -rf "$SITE" /var/www/html/unpacked
  limit 60 docker exec -u www-data "$BOX" php -r '
    $zip = new ZipArchive(); $zip->open("/tmp/wordpress-6.5.zip"); $zip->extractTo("/var/www/html/unpacked");
    rename("/var/www/html/unpacked/wordpress", "/var/www/html/oldest") || exit(1);
    foreach (["plugins", "themes"] as $folder) @mkdir("/var/www/html/oldest/wp-content/$folder", 0755, true);'
  # "-i" passes the text after <<< to wp-cli.
  limit 120 docker exec -i -u www-data "$BOX" php /tmp/wp --path="$SITE" config create \
     --dbname=wptest --dbuser=wp --dbpass=wptest --dbhost=mariadb:3306 --dbprefix=old_ --skip-check --extra-php \
     <<< "define('WP_DEBUG', true); define('WP_DEBUG_DISPLAY', false); define('WP_DEBUG_LOG', true); define('DISABLE_WP_CRON', true); define('WP_HTTP_BLOCK_EXTERNAL', true);" > /dev/null
  wp "$SITE" core install --url=http://localhost:8090/oldest --title="Oldest" --admin_user=admin --admin_password="$(cat $DATA/admin-password.txt)" --admin_email=admin@example.com --skip-email > /dev/null
  wp "$SITE" plugin install /tmp/woocommerce-9.0.2.zip --activate > /dev/null
  wp "$SITE" rewrite structure '/%postname%/' > /dev/null
  # See docker/setup.sh: this redirect would end the next "wp plugin ..." command without a message.
  wp "$SITE" transient delete _wc_activation_redirect > /dev/null 2>&1 || true
fi

# ---- 1. update from 0.3.1
wp "$SITE" plugin deactivate "$SLUG" 2>/dev/null || true
wp "$SITE" plugin is-installed dowaba-ai || wp "$SITE" plugin install /tmp/dowaba-ai-0.3.1.zip > /dev/null
wp "$SITE" plugin activate dowaba-ai > /dev/null 2>&1
limit 30 docker exec "$BOX" sh -c "rm -rf $SITE/wp-content/plugins/$SLUG && cp -a /var/www/html/wp-content/plugins/$SLUG $SITE/wp-content/plugins/"
wp "$SITE" plugin activate "$SLUG" > /dev/null 2>&1 || fail "activation next to the old plugin"
[[ "$(wp "$SITE" eval 'echo DOWABA_AI_VERSION, " ", has_action("admin_notices") ? "notice" : "";' 2>/dev/null)" == "0.3.1 notice" ]] || fail "the new copy must stay idle while the old one is active"
wp "$SITE" plugin deactivate dowaba-ai > /dev/null 2>&1
wp "$SITE" plugin delete dowaba-ai > /dev/null 2>&1
result=$(wp "$SITE" eval '
  global $wpdb;
  \DowabaAI\Installer::maybe_install();
  echo DOWABA_AI_VERSION, " ", (int) (bool) $wpdb->get_var("SHOW TABLES LIKE \"{$wpdb->prefix}dowaba_audit\""), " ", get_option("dowaba_ai_audit_retention_days"), " ", get_option("dowaba_ai_status"), " ", get_option("dowaba_ai_scope_write");' 2>/dev/null)
[[ "$result" == "0.4.2 1 30 0 0" ]] || fail "after the old plugin is deleted: $result"
echo "update from 0.3.1: passed"

# ---- 2. the 10 functions
functional "$SITE"

# The screen and the texts for the AI are Turkish in a Turkish store, also before WordPress 6.8.
title=$(wp "$SITE" eval 'add_filter("pre_determine_locale", fn() => "tr_TR"); unload_textdomain("dowaba-ai-chatbot-for-woocommerce", true); echo __("Connect your store", "dowaba-ai-chatbot-for-woocommerce");' 2>/dev/null)
[[ "$title" == "Mağazanızı bağlayın" ]] || fail "Turkish text: $title"
echo "translation: passed"

# ---- 3. delete the plugin
orders="$(wp "$SITE" eval 'echo count(wc_get_orders(["limit" => -1, "return" => "ids"]));' 2>/dev/null)"
wp "$SITE" plugin deactivate "$SLUG" > /dev/null 2>&1
wp "$SITE" plugin uninstall "$SLUG" > /dev/null 2>&1
left=$(wp "$SITE" eval '
  global $wpdb;
  echo $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE \"%dowaba%\""), " ",
       (int) (bool) $wpdb->get_var("SHOW TABLES LIKE \"{$wpdb->prefix}dowaba%\""), " ", count(wc_get_orders(["limit" => -1, "return" => "ids"]));' 2>/dev/null)
[[ "$orders" -gt 0 && "$left" == "0 0 $orders" ]] || fail "after deleting the plugin: options, table, orders = $left (orders before: $orders)"
echo "delete: passed"

errors=$(limit 20 docker exec "$BOX" sh -c "grep -i 'dowaba' $SITE/wp-content/debug.log 2>/dev/null | grep -E 'PHP (Fatal|Warning|Notice|Deprecated)' | head -5" || true)
[[ -z "$errors" ]] || fail "PHP messages: $errors"
