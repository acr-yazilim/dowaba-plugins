# Shared by the test scripts. Use with: source test/lib.sh
SLUG="dowaba-ai-chatbot-for-woocommerce"
BOX="dwb-woo-wordpress"

# macOS has no `timeout`. A docker call that hangs must not block the tests.
limit() { local seconds="$1"; shift; perl -e 'alarm shift; exec @ARGV' "$seconds" "$@"; }

# wp <folder> <wp-cli arguments>   folder: /var/www/html (current) or /var/www/html/oldest
wp() {
  local site="$1"; shift
  limit "${WP_LIMIT:-300}" docker exec -u www-data "$BOX" php /tmp/wp --path="$site" "$@"
}

# Fills one store with demo data and runs the 10 functions in it.
functional() {
  local site="$1" seed="/tmp/seed-$(basename "$1").json"
  wp "$site" eval-file /tmp/dowaba-test/seed.php 2>/dev/null | tail -1 | limit 20 docker exec -i -u www-data "$BOX" sh -c "cat > $seed"
  wp "$site" eval-file /tmp/dowaba-test/functional.php "$seed" 2>&1 | grep -v sendmail
}
