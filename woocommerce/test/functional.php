<?php
/**
 * Calls the 10 functions inside WordPress and checks the answers.
 * Run by test/run.sh with: wp eval-file functional.php <seed.json>
 */
if (!defined('ABSPATH') || !str_contains(home_url(), '//localhost:8090')) {
    exit("Only for the local test store.\n");
}

use DowabaAI\{Admin, Auth, AuditLogger, Catalog, Manifest, OrderPreview, Phone, StoreCart};

require_once DOWABA_AI_PLUGIN_DIR . 'includes/class-dowaba-admin.php';

$seed = json_decode(file_get_contents($args[0]), true);
$ids  = $seed['ids'];
$key  = $seed['key'];
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
global $wpdb; // This file runs inside a function of WP-CLI.

$passed = 0;
$failed = 0;
$same = static function (string $name, $expected, $actual) use (&$passed, &$failed): void {
    if ($expected === $actual) {
        $passed++;
        return;
    }
    $failed++;
    echo "FAILED  $name\n  expected: ", wp_json_encode($expected), "\n  actual:   ", wp_json_encode($actual, JSON_UNESCAPED_UNICODE), "\n";
};
$call = static function (string $method, string $path, $params = [], ?string $token = null) use ($key): array {
    $request = new WP_REST_Request($method, '/dowaba/v1' . $path);
    $request->set_header('Authorization', 'Bearer ' . ($token ?? $key));
    if ($method === 'GET') {
        $request->set_query_params($params);
    } else {
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(wp_json_encode($params));
    }
    $response = rest_do_request($request);
    return [$response->get_status(), $response->get_data()];
};
$names = static fn(array $answer): array => array_column($answer[1]['data'] ?? [], 'name');
$log_count = static function (): int {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $wpdb->prefix . DOWABA_AI_AUDIT_TABLE));
};
$order_count = static fn(): int => count(wc_get_orders(['limit' => -1, 'status' => 'any', 'return' => 'ids']));

// Checkout links exist since WooCommerce 10. In older stores the plugin sends no such link.
$has_checkout_links = version_compare(WC_VERSION, '10.0', '>=');
$checkout_link      = static fn(string $products, ?string $otherwise): ?string => $has_checkout_links ? home_url('/checkout-link/?products=' . $products) : $otherwise;

// ================================================================== key, scope and address

foreach (['/products', '/product/' . $ids['cup'], '/compare', '/stock', '/categories'] as $path) {
    $same("$path refuses a wrong key", 401, $call('GET', $path, ['q' => 'x'], 'wcm_' . str_repeat('0', 64))[0]);
}
foreach (['/order/status', '/customer/lookup', '/cart/recover', '/order/preview', '/order/confirm'] as $path) {
    $same("$path refuses a wrong key", 401, $call('POST', $path, [], 'wcm_' . str_repeat('0', 64))[0]);
}
$same('refuses a text that is not a key', 401, $call('GET', '/categories', [], 'abc')[0]);

$before = $log_count();
$call('GET', '/categories', [], 'abc');
$same('a refused call is logged once', $before + 1, $log_count());
$call('GET', '/categories');
$same('an answered call is logged once', $before + 2, $log_count());

update_option('dowaba_ai_status', 0);
$before = $log_count();
$same('503 while the connection is off', 503, $call('GET', '/categories')[0]);
$call('GET', '/categories', [], 'abc');
$same('nothing is logged while the connection is off', $before, $log_count());
update_option('dowaba_ai_status', 1);

update_option('dowaba_ai_scope_write', 0);
$same('preview needs the write scope', 403, $call('POST', '/order/preview')[0]);
$same('confirm needs the write scope', 403, $call('POST', '/order/confirm')[0]);
$same('reading works without the write scope', 200, $call('GET', '/categories')[0]);
update_option('dowaba_ai_scope_write', 1);
update_option('dowaba_ai_scope_read', 0);
$same('reading needs the read scope', 403, $call('GET', '/products', ['q' => 'x'])[0]);
update_option('dowaba_ai_scope_read', 1);

update_option('dowaba_ai_ip_whitelist', '198.51.100.1');
$same('403 from an address that is not on the list', 403, $call('GET', '/categories')[0]);
update_option('dowaba_ai_ip_whitelist', '198.51.100.1, 203.0.113.0/24');
$same('200 from an address in an allowed range', 200, $call('GET', '/categories')[0]);
update_option('dowaba_ai_ip_whitelist', 'not-an-address');
$same('a broken list lets nobody in', 403, $call('GET', '/categories')[0]);
update_option('dowaba_ai_ip_whitelist', '');

foreach ([
    ['203.0.113.7', '203.0.113.7', true],
    ['203.0.113.8', '203.0.113.7', false],
    ['172.31.255.255', '172.16.0.0/12', true],
    ['172.32.0.1', '172.16.0.0/12', false],
    ['2001:db8:0:0::2', '2001:0db8::2', true],
    ['2001:db8:1::5', '2001:db8:1::/64', true],
    ['2001:db8:2::5', '2001:db8:1::/64', false],
    ['203.0.113.7', '2001:db8::/32', false],
] as [$ip, $list, $expected]) {
    $same("ip_in_list $ip in $list", $expected, Auth::ip_in_list($ip, $list));
}
$same('parse_ip_list', ['valid' => ['10.0.0.1', '10.0.0.0/8', '::1/128'], 'invalid' => ['10.0.0.0/33', '10.0.0.0/0', 'x', '1.2.3.4/a']],
    Auth::parse_ip_list('10.0.0.1, 10.0.0.0/8,::1/128,, 10.0.0.0/33, 10.0.0.0/0, x, 1.2.3.4/a'));

// ================================================================== manifest

$manifest = Manifest::build();
$same('schema version', '1.0', $manifest['schema_version']);
$same('10 functions with the contract names', array_keys(\DowabaAI\ScopeGuard::FUNCTION_SCOPES), array_column($manifest['functions'], 'slug'));
$check_schema = static function (array $node, string $path) use (&$check_schema, $same): void {
    if (($node['type'] ?? '') === 'array') {
        $same("$path has items", true, !empty($node['items']));
        $check_schema($node['items'], "{$path}[]");
    }
    if (($node['type'] ?? '') === 'object') {
        $same("$path has properties", true, !empty($node['properties']));
        array_walk($node['properties'], static fn($child, $name) => $check_schema($child, "$path.$name"));
    }
};
foreach ($manifest['functions'] as $function) {
    $check_schema($function['parameters'], $function['slug']);
}
$identity  = ['identity_channel' => '{{user.channel}}', 'identity_phone' => '{{user.phone}}'];
$functions = array_column($manifest['functions'], null, 'slug');
$same('customer lookup: only DoWaba sends the identity', $identity, $functions['wcm_customer_lookup']['http_config']['body_template']);
$same('saved cart: only DoWaba sends the identity', $identity, $functions['wcm_cart_recover']['http_config']['body_template']);
foreach (['wcm_customer_lookup', 'wcm_cart_recover'] as $slug) {
    $same("$slug: the AI cannot send a phone, e-mail or customer number", ['reason'], array_keys($functions[$slug]['parameters']['properties']));
}
// Personal data in the address of a request would be written to the access log of the server.
$same('order status: number and e-mail are in the body', ['order_id' => '{{arg.order_id}}', 'email' => '{{arg.email}}'], $functions['wcm_order_status']['http_config']['body_template']);
foreach ($functions as $slug => $function) {
    $in_address = $function['http_config']['url_template'] . ' ' . wp_json_encode($function['http_config']['query_template'] ?? []);
    $same("$slug: no personal data in the address", 0, preg_match('/user\.|email|phone|customer_id|order_id/', $in_address));
}
update_option('dowaba_ai_manifest_base_url', 'https://shop.example.com/');
$same('address behind a proxy', 'https://shop.example.com/wp-json/dowaba/v1', Manifest::base_url());
delete_option('dowaba_ai_manifest_base_url');

// ================================================================== products

$same('search needs a text', 400, $call('GET', '/products')[0]);
$same('search by name; drafts, private, password and hidden products stay out', ['Kahve Fincanı'], $names($call('GET', '/products', ['q' => 'fincan'])));
$same('search by SKU', ['Kahve Fincanı'], $names($call('GET', '/products', ['q' => 'KF-1'])));
$same('search by category', 2, count($names($call('GET', '/products', ['q' => 'Mutfak']))));
$same('search limit', 1, count($names($call('GET', '/products', ['q' => 'Mutfak', 'limit' => 1]))));

// More hidden products than the search reads at once. Visitors find only the last one. It was imported without a product type.
$crowd  = [];
$hidden = wc_get_product_visibility_term_ids()['exclude-from-search'];
for ($i = 0; $i <= Catalog::PAGE; $i++) {
    $wpdb->insert($wpdb->posts, ['post_type' => 'product', 'post_status' => 'publish', 'post_title' => sprintf('Sandalye %05d', $i)]);
    $crowd[] = $wpdb->insert_id;
    $i < Catalog::PAGE && $wpdb->insert($wpdb->term_relationships, ['object_id' => $wpdb->insert_id, 'term_taxonomy_id' => $hidden]);
}
$same('a product behind many hidden products', [end($crowd)], array_column($call('GET', '/products', ['q' => 'Sandalye'])[1]['data'], 'product_id'));
foreach (['posts' => 'ID', 'term_relationships' => 'object_id'] as $table => $column) {
    $wpdb->query("DELETE FROM {$wpdb->$table} WHERE $column IN (" . implode(',', $crowd) . ')');
}

// A plugin that hides products with a filter, not in the database.
$names_shown = $names($call('GET', '/products', ['q' => 'Mutfak']));
$hide_first  = static fn($value, $product) => $product->get_name() === $names_shown[0] ? 'hidden' : $value;
add_filter('woocommerce_product_get_catalog_visibility', $hide_first, 10, 2);
$same('a product hidden by another plugin does not take the place of the next one', [$names_shown[1]], $names($call('GET', '/products', ['q' => 'Mutfak', 'limit' => 1])));
remove_filter('woocommerce_product_get_catalog_visibility', $hide_first, 10);

$same('search without a result', 0, $call('GET', '/products', ['q' => 'zzzz'])[1]['count']);

$cup = $call('GET', '/product/' . $ids['cup'])[1]['data'];
$same('price', 100.0, $cup['price']);
$same('no price before sale', null, $cup['original_price']);
$same('counted stock', 5, $cup['stock']);
$same('plain text description', 'Porselen & el yapımı', $cup['description']);
$same('attribute names instead of term IDs', ['Color' => 'Blue, Red'], $cup['attributes']);
$same('link to the checkout', $checkout_link($ids['cup'] . ':1', null), $cup['buy_url']);

$glass = $call('GET', '/product/' . $ids['glass'])[1]['data'];
$same('sale price', [150.0, 200.0], [$glass['price'], $glass['original_price']]);
$same('name without HTML codes', 'Çay Bardağı & Tabağı', $glass['name']);
$same('stock that is not counted is empty, not 0', [null, true], [$glass['stock'], $glass['in_stock']]);

$shirt = $call('GET', '/product/' . $ids['shirt'])[1]['data'];
$same('price range of a variable product', [300.0, 350.0], [$shirt['price'], $shirt['price_max']]);
$same('variations can be ordered', [[$ids['shirt_s'], 300.0], [$ids['shirt_m'], 350.0]], array_map(static fn($v) => [$v['product_id'], $v['price']], $shirt['variations']));
$same('no buy link before a variation is chosen', null, $shirt['buy_url']);
$same('a product without a price is not free', [null, null], array_values(array_intersect_key($call('GET', '/product/' . $ids['no_price'])[1]['data'], ['price' => 1, 'buy_url' => 1])));
foreach (['draft', 'private', 'password', 'hidden', 'hidden_shirt', 'hidden_shirt_s'] as $name) {
    $same("$name product is not found", 404, $call('GET', '/product/' . $ids[$name])[0]);
    $same("$name product has no stock answer", 404, $call('GET', '/stock', ['product_id' => $ids[$name]])[0]);
}
foreach (['draft' => 'GIZLI-1', 'hidden product' => 'LF-1', 'variation of a hidden product' => 'LT-S'] as $name => $sku) {
    $same("$name is not found by SKU", 404, $call('GET', '/stock', ['sku' => $sku])[0]);
    $same("$name is not found by searching the SKU", 0, $call('GET', '/products', ['q' => $sku])[1]['count']);
}
// "Shop only" and "Search results only" are not hidden: visitors find these products.
foreach (['catalog', 'search'] as $visibility) {
    $glass = wc_get_product($ids['glass']);
    $glass->set_catalog_visibility($visibility);
    $glass->save();
    $same("a product with the visibility '$visibility' can be read", 200, $call('GET', '/product/' . $ids['glass'])[0]);
}
$glass->set_catalog_visibility('visible');
$glass->save();
$same('stock by SKU', 5, $call('GET', '/stock', ['sku' => 'KF-1'])[1]['data']['stock']);
$same('sold out', false, $call('GET', '/stock', ['product_id' => $ids['sold_out']])[1]['data']['in_stock']);

$compare = $call('GET', '/compare', ['ids' => $ids['cup'] . ',' . $ids['glass']])[1]['data'];
$same('compare: price range', ['min' => 100.0, 'max' => 150.0], $compare['price_range']);
$same('compare: different attribute', ['Color' => [$ids['cup'] => 'Blue, Red', $ids['glass'] => 'Red']], (array) $compare['unique_differences']);
$same('compare accepts a list', 200, $call('GET', '/compare', ['ids' => [$ids['cup'], $ids['glass']]])[0]);
$same('compare accepts JSON text', 200, $call('GET', '/compare', ['ids' => '[' . $ids['cup'] . ',' . $ids['glass'] . ']'])[0]);
$same('compare needs two products', 400, $call('GET', '/compare', ['ids' => $ids['cup']])[0]);
$same('compare hides drafts', 404, $call('GET', '/compare', ['ids' => $ids['cup'] . ',' . $ids['draft']])[0]);
$same('compare hides hidden products', 404, $call('GET', '/compare', ['ids' => $ids['cup'] . ',' . $ids['hidden']])[0]);

$same('category name without HTML codes', true, in_array('Mutfak & Banyo', $names($call('GET', '/categories')), true));

update_option('woocommerce_tax_display_shop', 'excl');
$same('prices follow the tax display of the shop', 83.33, round($call('GET', '/product/' . $ids['cup'])[1]['data']['price'], 2));
update_option('woocommerce_tax_display_shop', 'incl');

// ================================================================== orders and customers (reading)

$found = $call('POST', '/order/status', ['order_id' => $ids['order'], 'email' => 'AYSE@example.com'])[1]['data'];
$same('order with the correct e-mail', ['completed', 150.0], [$found['status'], $found['total']]);
$same('the order number can be a text', 200, $call('POST', '/order/status', ['order_id' => (string) $ids['order'], 'email' => 'ayse@example.com'])[0]);
$same('order with a wrong e-mail', 404, $call('POST', '/order/status', ['order_id' => $ids['order'], 'email' => 'x@example.com'])[0]);
foreach ([
    'no e-mail'             => ['order_id' => $ids['order']],
    'no order number'       => ['email' => 'ayse@example.com'],
    'a list as e-mail'      => ['order_id' => $ids['order'], 'email' => ['ayse@example.com']],
    'a list as number'      => ['order_id' => [$ids['order']], 'email' => 'ayse@example.com'],
    'a body without fields' => 5,
] as $case => $params) {
    $same("order status: $case", 400, $call('POST', '/order/status', $params)[0]);
}
// Version 0.3 wrote this address into every order without e-mail: knowing it must not open such an order.
$old_order = wc_create_order();
$old_order->set_billing_email('guest@dowaba.local');
$old_order->save();
$same('order with the fixed address of version 0.3', 404, $call('POST', '/order/status', ['order_id' => $old_order->get_id(), 'email' => 'Guest@dowaba.local'])[0]);
$old_order->delete(true);
$refund = wc_create_refund(['order_id' => $ids['order'], 'amount' => 10]);
$same('a refund number is not an order', 404, $call('POST', '/order/status', ['order_id' => $refund->get_id(), 'email' => 'ayse@example.com'])[0]);

// Customer data is only for the person who writes from the phone number of the account, proven by WhatsApp.
$from     = static fn(string $channel, string $phone): array => ['identity_channel' => $channel, 'identity_phone' => $phone];
$ayse     = $from('whatsapp', '905321234567');
$answer   = $call('POST', '/customer/lookup', $ayse);
$customer = $answer[1]['data'] ?? $answer;
$same('WhatsApp with the number of the account', [200, 'Ayşe', [$ids['order']]], [$answer[0], $customer['first_name'] ?? null, array_column($customer['recent_orders'] ?? [], 'order_id')]);
$same('the answer has no e-mail address and no phone number', ['first_name', 'customer_since', 'recent_orders'], array_keys($customer));
$same('the answer has no e-mail address and no phone number (text)', 0, preg_match('/ayse@|532|4567/', wp_json_encode($customer)));

foreach (['/customer/lookup', '/cart/recover'] as $path) {
    foreach ([
        'Instagram with the same number'          => $from('instagram', '905321234567'),
        'the website chat with the same number'   => $from('widget', '905321234567'),
        'a phone call (the caller ID can be fake)' => $from('voice', '905321234567'),
        'a number without a channel'              => ['identity_phone' => '905321234567'],
        'WhatsApp without a number'               => ['identity_channel' => 'whatsapp'],
        'version 0.3: typed phone number'         => ['phone' => '05321234567'],
        'version 0.3: typed e-mail address'       => ['email' => 'ayse@example.com'],
        'version 0.3: customer number'            => ['customer_id' => $ids['customer']],
        'WhatsApp and a typed phone number'       => ['identity_channel' => 'whatsapp', 'phone' => '05321234567'],
        'no data'                                 => [],
    ] as $case => $params) {
        $refused_answer = $call('POST', $path, $params);
        $same("$path: $case", [403, 'identity_not_verified', false], [$refused_answer[0], $refused_answer[1]['error'], isset($refused_answer[1]['data'])]);
        $same("$path: $case: the AI learns the other way", true, str_contains($refused_answer[1]['message'], 'wcm_order_status'));
    }
    $same("$path: unknown number", [404, 'customer_not_found'], [($a = $call('POST', $path, $from('whatsapp', '905550000000')))[0], $a[1]['error']]);
    $same("$path: only the last digits are the same", 404, $call('POST', $path, $from('whatsapp', '495321234567'))[0]);
    $same("$path: a short number", 404, $call('POST', $path, $from('whatsapp', '4567'))[0]);
}
// Personal data in the address of a request is not accepted, also not with a correct key.
foreach ([
    '/customer/lookup' => [$ayse, 403],
    '/cart/recover'    => [$ayse, 403],
    '/order/status'    => [['order_id' => $ids['order'], 'email' => 'ayse@example.com'], 400],
] as $path => [$params, $status]) {
    $same("$path: GET does not exist", [404, 'rest_no_route'], [($a = $call('GET', $path, $params))[0], $a[1]['code']]);
    $request = new WP_REST_Request('POST', '/dowaba/v1' . $path);
    $request->set_header('Authorization', 'Bearer ' . $key);
    $request->set_query_params($params);
    $same("$path: data in the address is not read", $status, rest_do_request($request)->get_status());
}
$same('version 0.3: order number and e-mail in the address', 404, $call('GET', '/order/' . $ids['order'], ['email' => 'ayse@example.com'])[0]);
// The typed fields of version 0.3 cannot select another customer.
$twin = wc_create_new_customer('fatma@example.com', 'fatma', wp_generate_password(), ['first_name' => 'Fatma']);
$same('a typed e-mail address does not change the person', 'Ayşe', $call('POST', '/customer/lookup', $ayse + ['email' => 'fatma@example.com'])[1]['data']['first_name'] ?? null);

// Number in the account => answer with the billing country TR, answer without a billing country.
// The store itself is in Türkiye. That is not a reason to read "0532..." of an account without a country as Turkish.
$same('the test store is in Türkiye', 'TR', WC()->countries->get_base_country());
foreach ([
    '0532 123 45 67'      => [200, 404],
    '5321234567'          => [200, 404],
    '905321234567'        => [200, 404],
    '+90 (532) 123-45-67' => [200, 200],
    '(+90) 532 123 45 67' => [200, 200],
    '00905321234567'      => [200, 404], // "00" is an exit code only in some countries.
    '+90 0532 123 45 67'  => [404, 404], // Complete, but another number: nothing is cut off.
    '+49 532 1234567'     => [404, 404],
] as $stored => [$with_country, $without_country]) {
    update_user_meta($ids['customer'], 'billing_phone', (string) $stored);
    $same("account in TR with the number $stored", $with_country, $call('POST', '/customer/lookup', $ayse)[0]);
    update_user_meta($ids['customer'], 'billing_country', '');
    $same("account without a country, with the number $stored", $without_country, $call('POST', '/customer/lookup', $ayse)[0]);
    update_user_meta($ids['customer'], 'billing_country', 'TR');
}
update_user_meta($ids['customer'], 'billing_phone', '+90 532 123 45 67');

foreach ([
    ['447911123456', '+44 (0)7911 123456', '44', true],
    ['33612345678', '06 12 34 56 78', '33', true],
    ['390612345678', '06 1234 5678', '39', true],      // Italy keeps the zero.
    ['390612345678', '+39 06 1234 5678', '39', true],
    ['39612345678', '+39 06 1234 5678', '39', false],  // Without the zero it is another number.
    ['39612345678', '0039 06 1234 5678', '39', false],
    ['905321234567', '0532 123 45 68', '90', false],
    ['18295551234', '829-555-1234', '1', true],
    ['18095551234', '555-1234', '1', false],           // The area code is missing: it could be 809, 829 or 849.
    ['18095551234', '+1 809 555 1234', '', true],
    ['905321234567', '0532 123 45 67', '90', true],
    ['905321234567', '532-123-45-67', '90', true],
    ['905321234567', '905321234567', '90', true],
    ['905321234567', '+90 (532) 123 45 67', '90', true],
    ['905321234567', '(+90) 532 123 45 67', '90', true],
    ['905321234567', '0090 532 123 45 67', '90', true],
    ['905321234567', '+90 532 123 45 67', '49', true],
    ['+90 532 123 45 67', '0532 123 45 67', '90', true],
    ['447911123456', '+44 (0)7911 123456', '44', true],
    ['390612345678', '06 12345678', '39', true],
    ['393311234567', '331 1234567', '39', true],
    ['393931234567', '393 1234567', '39', true],
    ['393311234567', '393311234567', '39', true],
    ['3903311234567', '+39 (0)331 1234567', '90', true],
    ['2250712345678', '07 12 34 56 78', '225', true],
    ['2250712345678', '+225 (0)7 12 34 56 78', '225', true],
    ['225712345678', '+225 (0)7 12 34 56 78', '225', false],
    ['2290197123456', '01 97 12 34 56', '229', true],
    ['3780549881234', '0549 881234', '378', true],
    ['242061234567', '06 123 4567', '242', true],
    ['43151234', '01 51234', '43', true], // the shortest numbers
    ['43151234', '+43 1 51234', '43', true],
    // The landline 0331 1234567 and the mobile phone 331 1234567 belong to two people.
    ['393311234567', '0331 1234567', '39', false],
    ['393311234567', '(0)331 1234567', '39', false],
    ['393311234567', '+39 (0)331 1234567', '39', false],
    ['393311234567', '0039 (0)331 1234567', '90', false],
    ['393311234567', '00 39 (0)331 1234567', '49', false],
    ['393906123456', '39 06 123456', '39', false],
    ['225712345678', '07 12 34 56 78', '225', false],
    ['24261234567', '06 123 4567', '242', false],
    // Two meanings: Düsseldorf with the country code, or Emden (04921) without its zero.
    ['494921123456', '04921 123456', '49', true],
    ['4921123456', '4921 123456', '49', false],
    ['49211234567', '4921 1234567', '49', false],
    ['4949211234567', '49 211 234567', '49', false],
    ['491701234567', '491 701234567', '49', false],
    ['491701234567', '+491701234567', '49', true],
    ['46468123456', '46 8 123456', '46', false],
    ['436641234567', '0664 1234567', '43', true],
    ['434352234567', '43 5223 4567', '43', false],
    ['6262212345678', '62 21 2345678', '62', false],
    ['358358223456', '358 2 23456', '358', false],
    ['358401234567', '040 1234567', '358', true],
    ['35235223456', '352 23456', '352', false],
    ['95951234567', '95 1 234567', '95', false],
    // 001 and 009 are exit codes: after them comes Singapore (65).
    ['16592345678', '001 65 9234 5678', '65', false],
    ['96597123456', '009 65 9712 3456', '234', false],
    ['12498912345', '0012 49 89 12345', '591', false],
    ['116592345678', '0011 65 9234 5678', '61', false],
    ['6592345678', '9234 5678', '65', true],
    // An extension is not a part of the number.
    ['48664123456', '48 664 12 34 wew. 56', '48', false],
    ['48664123456', '48 664 12 34 #56', '48', false],
    ['48664123456', "48 664 12 34 \u{FF03}56", '48', false],
    ['48664123456', '48 664 12 34 / 56', '48', false],
    ['48664123456', '48 664 12 34 (56)', '48', false],
    ['48664123456', '48 664 12 34 - 56', '48', false],
    ['48664123456', "48 664 12 34\n56", '48', false],
    ['905321234567', '0532 - 123 45 67', '90', true],
    ['905321234567', '0532 123 - 45 67', '90', true],
    ['15551234567', '(555) 123 - 4567', '1', true],
    ['905321234567', '0532 - 123 - 45 - 67', '90', true],
    ['34612345678', '+34 612 - 345 - 678', '34', true],
    ['905321234567', "0532 123 45 67\n", '90', true],
    ['905321234567', '0090 (0)532 123 45 67', '49', true],
    ['905321234567', '0532 1(0)2 34 567', '90', false], // this zero is a dialled digit
    ['5321234567', 'WhatsApp+ 532 123 45 67', '90', false],
    ['15123456789', 'Tel + SMS: 1512 3456789', '49', false],
    ['5351234567', 'SMS + WhatsApp: 535 123 45 67', '90', false],
    ['442079460958', '+44 (0)20 7946 0958', '39', true],
    ['442079460958', '00 44 (0)20 7946 0958', '44', true],
    ['494921123456', '(0)4921 123456', '49', true],
    ['905321234567', 'Tel: +90 532 123 45 67', '49', true],
    // Digits of other scripts: without them another number would remain.
    ['79111234567', "\u{FF0B}\u{FF14}\u{FF14} 7911 1234567", '44', false],
    ['79111234567', "+\u{0664}\u{0664} 7911 1234567", '44', false],
    ['393311234567', "\u{FF10}331 1234567", '39', false],
    ['905321234567', "0532 1\u{FF15}23 45 67", '90', false],
    ['48664123456', '48 664 12 34: 56', '48', false],
    ['49211234567', '0211/234567', '49', true],
    ['905321234567', "0532\u{00A0}123\u{2013}45.67", '90', true],
    ['48664123456', 'Tel: 664 123 456', '48', true],
    ['85268251234', "\u{FF0B}682 51234", '852', false],
    ['905321234567', "\u{FF0B}90 532 123 45 67", '49', true],
    ['33612345678', '33612345678', '33', true],
    ['33612345678', '06 12 34 56 78', '33', true],
    ['13055550123', '1 305 555 0123', '1', true],
    ['13055550123', '(305) 555-0123', '1', true],
    ['905321234567', "\u{200E}+90 532 123 45 67", '49', true], // copied from a phone
    ['905352345678', "\u{200E}+53 5 234 5678", '90', false],
    ['905321234567', '0533 123 45 67', '90', false],
    ['905321234567', '0532 123 45 67', '49', false], // the same digits in another country
    ['905321234567', '0532 123 45 67', '', false], // unknown country: nothing is guessed
    ['905321234567', '0090 532 123 45 67', '', false], // 00 is an exit code only in some countries
    ['905321234567', '1234567', '90', false], // only the last digits are the same
    ['905321234567', '+1 905 321 23 45 67', '90', false],
    ['1234567', '1234567', '90', false], // too short for a proof
    ['1234567', '+1234567', '90', false],
    ['905321234567', '', '90', false],
    ['', '', '90', false],
] as [$verified, $stored, $code, $expected]) {
    $same("Phone::matches $verified = '$stored' ($code)", $expected, Phone::matches($verified, $stored, $code));
}
foreach ([['+90', '90'], ['', ''], [['+1809', '+1829', '+1849'], '1'], [['+1787', '+1939'], '1'], [[], ''], ['+1876', '1'], ['+1', '1'], ['+441534', '44'], ['+44', '44'], ['+35818', '358'], ['+7', '7'], ['+353', '353']] as [$value, $code]) {
    $same('Phone::country_code ' . wp_json_encode($value), $code, Phone::country_code($value));
}
// The same with the real list of this WooCommerce version.
foreach (['TR' => '90', 'DO' => '1', 'PR' => '1', 'US' => '1', 'JE' => '44', 'IT' => '39', '' => '', 'XX' => ''] as $country => $code) {
    $same("country code of '$country'", $code, Phone::country_code(WC()->countries->get_country_calling_code($country)));
}
// An account in the Dominican Republic, through the whole function.
$dominican = wc_create_new_customer('luis@example.com', 'luis', wp_generate_password(), ['first_name' => 'Luis']);
update_user_meta($dominican, 'billing_phone', '829-555-1234');
update_user_meta($dominican, 'billing_country', 'DO');
$same('account in the Dominican Republic', 'Luis', $call('POST', '/customer/lookup', $from('whatsapp', '18295551234'))[1]['data']['first_name'] ?? null);
$same('the same local number in another area is another person', 404, $call('POST', '/customer/lookup', $from('whatsapp', '18095551234'))[0]);

update_user_meta($twin, 'billing_phone', '+905321234567');
$same('two accounts with one number: nobody is chosen', [404, 404], [$call('POST', '/customer/lookup', $ayse)[0], $call('POST', '/cart/recover', $ayse)[0]]);
update_user_meta($twin, 'billing_phone', '+905320000000');

// 200 accounts with the same last digits: the search reaches its limit before it sees every account with the number.
$crowd = [];
for ($i = 0; $i < 200; $i++) {
    $wpdb->insert($wpdb->users, ['user_login' => "crowd$i", 'user_nicename' => "crowd$i"]);
    $crowd[] = $wpdb->insert_id;
    add_user_meta($wpdb->insert_id, 'billing_phone', '+99 123 45 67');
}
$same('too many accounts with the same last digits: nobody is chosen', 404, $call('POST', '/customer/lookup', $ayse)[0]);
foreach (['users' => 'ID', 'usermeta' => 'user_id'] as $table => $column) {
    $wpdb->query("DELETE FROM {$wpdb->$table} WHERE $column IN (" . implode(',', $crowd) . ')');
}
wp_cache_flush(); // WordPress keeps the result of the last user search.

$cart = $call('POST', '/cart/recover', $ayse);
$same('saved cart: link with the public products only', $checkout_link($ids['cup'] . ':2,' . $ids['shirt_m'] . ':1', wc_get_cart_url()), $cart[1]['data']['recover_link'] ?? $cart);
$same('no saved cart: no invented link', [404, 'no_saved_cart'], [($a = $call('POST', '/cart/recover', $from('whatsapp', '905320000000')))[0], $a[1]['error']]);

// ================================================================== creating an order

$buyer   = ['name' => 'Ali Can Demir', 'phone' => '0555 111 22 33', 'address' => 'Bağdat Cad. 1', 'city' => 'İstanbul'];
$preview = static fn(array $items, array $customer) => $call('POST', '/order/preview', ['items' => $items, 'customer' => $customer]);
$confirm = static fn($id, $yes = true) => $call('POST', '/order/confirm', ['preview_id' => $id, 'confirmed' => $yes]);
$line    = static fn(string $name, int $quantity = 1): array => ['product_id' => $ids[$name], 'quantity' => $quantity];

$same('preview needs items', 400, $preview([], $buyer)[0]);
$same('preview needs a contact', 400, $preview([$line('cup')], ['name' => 'x'])[0]);
$same('preview needs an address for delivery', ['address', 'city'], $preview([$line('cup')], ['phone' => '1'])[1]['missing'] ?? null);
foreach (['draft', 'hidden', 'hidden_shirt', 'hidden_shirt_s'] as $name) {
    $same("preview refuses the product '$name'", [404, 'product not found'], [($p = $preview([$line($name)], $buyer))[0], $p[1]['error']]);
}
$same('preview refuses more than the stock', [409, 5], [($p = $preview([$line('cup', 6)], $buyer))[0], $p[1]['stock_issues'][0]['available_stock'] ?? null]);
$same('preview refuses an impossible quantity', 400, $preview([$line('cup', PHP_INT_MAX)], $buyer)[0]);
$same('the same product twice counts together', 409, $preview([$line('cup', 3), $line('cup', 3)], $buyer)[0]);
$same('preview refuses a sold out product', 409, $preview([$line('sold_out')], $buyer)[0]);
$same('preview refuses a product without a price', 409, $preview([$line('no_price')], $buyer)[0]);
$same('preview asks for a variation', 2, count($preview([$line('shirt')], $buyer)[1]['variations'] ?? []));
$same('no delivery to this country', 409, $preview([$line('cup')], $buyer + ['country' => 'DE'])[0]);

$orders = $order_count();
$answer = $preview([$line('cup', 2)], $buyer);
$sum    = $answer[1]['summary'] ?? $answer;
$same('Istanbul: goods 200, delivery 20 + 20% tax, total 224', [200.0, 24.0, 'Istanbul courier', 224.0], [$sum['subtotal'], $sum['shipping_cost'], $sum['shipping_method'], $sum['total']]);
$same('a preview creates no order', $orders, $order_count());
$sum = $preview([$line('cup')], ['city' => 'Ankara'] + $buyer)[1]['summary'];
$same('Ankara: other shipping zone', 148.0, $sum['total']);
$sum = $preview([$line('glass', 4)], ['city' => 'Ankara'] + $buyer)[1]['summary'];
$same('free delivery from 500', ['Free delivery', 600.0], [$sum['shipping_method'], $sum['total']]);
$sum = $preview([$line('virtual')], ['email' => 'dijital@example.com'])[1]['summary'];
$same('a digital product needs no address', 50.0, $sum['total']);

$same('confirm: wrong format', 400, $confirm('prv_1')[0]);
$same('confirm: customer said no', 400, $confirm($answer[1]['preview_id'], false)[0]);
$same('confirm: unknown preview', 410, $confirm('prv_' . str_repeat('a', 24))[0]);

$done  = $confirm($answer[1]['preview_id']);
$same('confirm creates the order', 200, $done[0]);
$order = wc_get_order($done[1]['data']['order_id']);
$same('order total = approved total', 224.0, (float) $order->get_total());
$same('order state', 'pending', $order->get_status());
$same('order lines', [2, 1], [array_values($order->get_items())[0]->get_quantity(), count($order->get_shipping_methods())]);
$same('order name', ['Ali Can', 'Demir'], [$order->get_billing_first_name(), $order->get_billing_last_name()]);
$same('order address', ['İstanbul', 'TR34', 'TR'], [$order->get_shipping_city(), $order->get_shipping_state(), $order->get_shipping_country()]);
$same('no invented e-mail', '', $order->get_billing_email());
$same('no payment method is chosen for the customer', '', $order->get_payment_method());
$same('payment link', $order->get_checkout_payment_url(), $done[1]['data']['payment_url']);
$same('order source', 'dowaba-ai', $order->get_created_via());
$same('one preview, one order', 410, $confirm($answer[1]['preview_id'])[0]);
$same('exactly one new order', $orders + 1, $order_count());
$order->calculate_totals();
$same('recalculating in the admin does not change the total', 224.0, (float) $order->get_total());

$answer = $preview([$line('shirt_m')], $buyer);
$done   = $confirm($answer[1]['preview_id']);
$item   = array_values(wc_get_order($done[1]['data']['order_id'])->get_items())[0];
$same('variation in the order', [$ids['shirt'], $ids['shirt_m'], 'M'], [$item->get_product_id(), $item->get_variation_id(), $item->get_meta('size')]);

$orders = $order_count();
$answer = $preview([$line('glass')], $buyer);
$glass  = wc_get_product($ids['glass']);
$glass->set_sale_price('170');
$glass->save();
$done = $confirm($answer[1]['preview_id']);
$same('price changed after the approval: no order', [409, 174.0, 194.0], [$done[0], $done[1]['approved_total'] ?? null, $done[1]['current_total'] ?? null]);
$same('no order was created', $orders, $order_count());

// The shop hides the parent product between the preview and the approval.
$answer = $preview([$line('shirt_m')], $buyer);
$shirt  = wc_get_product($ids['shirt']);
$shirt->set_catalog_visibility('hidden');
$shirt->save();
$same('product hidden after the preview: no order', [200, 404, $orders], [$answer[0], $confirm($answer[1]['preview_id'])[0], $order_count()]);
$shirt->set_catalog_visibility('visible');
$shirt->save();
$same('product visible again', 200, $preview([$line('shirt_m')], $buyer)[0]);
// Other plugins hide products with this filter, for example for some countries.
$hide = static fn(string $visibility, WC_Product $product): string => $product->get_id() === $ids['shirt'] ? 'hidden' : $visibility;
add_filter('woocommerce_product_get_catalog_visibility', $hide, 10, 2);
$same('product hidden by another plugin: no order for its variation', 404, $preview([$line('shirt_m')], $buyer)[0]);
remove_filter('woocommerce_product_get_catalog_visibility', $hide, 10);

$id = OrderPreview::generate_id();
OrderPreview::store($id, ['x' => 1]);
$same('consume returns the preview once', [['x' => 1], null], [OrderPreview::consume($id), OrderPreview::consume($id)]);

$state = static fn(array $customer): string => StoreCart::normalize_customer($customer)['state'];
$same('province from the city', ['TR34', 'TR34', 'TR06', 'TR35', ''], [$state(['city' => 'istanbul']), $state(['city' => 'Kadıköy / İstanbul']), $state(['state' => 'TR06']), $state(['city' => 'İZMİR']), $state(['city' => 'Atlantis'])]);

// ================================================================== setup screen

$url = Admin::connect_url('wcm_abc');
$same('connect link', 'https://dowaba.com/admin/connect?platform=woocommerce&manifest=' . rawurlencode(home_url('/wp-json/dowaba/v1/manifest')) . '#k=wcm_abc', $url);
$same('connect link for a new account', true, str_contains(Admin::connect_url('wcm_abc', true), '&signup=1#k='));
foreach (['http://localhost:8090' => 1, 'https://shop.test' => 1, 'http://192.168.1.5' => 1, 'http://shop.example.com' => 1, 'https://shop.example.com' => 0] as $address => $count) {
    $same("warnings for $address", $count, count(Admin::address_warnings($address)));
}
$admin = get_users(['role' => 'administrator', 'number' => 1])[0];
wp_set_current_user($admin->ID);
$render = static function (): string {
    ob_start();
    Admin::render_page();
    return (string) ob_get_clean();
};
$html = $render();
$same('screen: connected', true, str_contains($html, 'Your store is connected') && str_contains($html, 'dowaba_ai_disconnect'));
$same('screen: the key and its hash are not printed', false, str_contains($html, $key) || str_contains($html, get_option('dowaba_ai_api_key_hash')));
// The button "Test the connection". The store calls itself, so the answers are prepared here.
$connection_test = static function (array $manifest_answer, array $function_answer): string {
    $prepared = static fn($answer, $args, $url) => str_ends_with($url, '/manifest') ? $manifest_answer : $function_answer;
    add_filter('pre_http_request', $prepared, 10, 3);
    $problem = (new ReflectionMethod(Admin::class, 'find_connection_problem'))->invoke(null);
    remove_filter('pre_http_request', $prepared, 10);
    return $problem;
};
$http_answer = static fn(int $status, $body): array => ['response' => ['code' => $status, 'message' => ''], 'headers' => [], 'cookies' => [], 'body' => is_string($body) ? $body : wp_json_encode($body)];
$good        = $http_answer(200, Manifest::build());
$refused     = static fn(string $token): array => $http_answer(401, ['message' => $call('GET', '/categories', [], $token)[1]['message']]);
$no_header   = rest_do_request(new WP_REST_Request('GET', '/dowaba/v1/categories'))->get_data()['message'];
$same('connection test: everything works', '', $connection_test($good, $refused('connection-test')));
$same('connection test: the REST API is blocked', true, str_contains($connection_test($http_answer(403, '<h1>Forbidden</h1>'), $good), '403'));
$same('connection test: the server removes the Authorization header', true, str_contains($connection_test($good, $http_answer(401, ['message' => $no_header])), 'Authorization'));

$hash = get_option('dowaba_ai_api_key_hash');
Auth::disconnect();
$same('after disconnect the old key is refused', 503, $call('GET', '/categories')[0]);
$html = $render();
$same('screen: first step has "connect" and "create account"', true, str_contains($html, 'dowaba_ai_connect') && str_contains($html, 'dowaba_ai_new_account'));
update_option('dowaba_ai_status', 1);
update_option('dowaba_ai_api_key_hash', $hash);
wp_set_current_user(0);

// ================================================================== log

// Everybody can send calls without a key. They must not fill the database.
$log  = $wpdb->prefix . DOWABA_AI_AUDIT_TABLE;
$busy = static function () use ($call, $log_count): int {
    $before = $log_count();
    for ($i = 0; $i < 40; $i++) {
        $call('GET', '/categories', [], 'abc');
    }
    return $log_count() - $before;
};
$wpdb->query($wpdb->prepare('DELETE FROM %i', $log));
$same('40 calls without a key: 30 rows', 30, $busy());
$same('40 more in the same minute: no row', 0, $busy());
update_option('dowaba_ai_ip_whitelist', '10.0.0.0/8');
$call('GET', '/categories');
update_option('dowaba_ai_ip_whitelist', '');
$same('a wrong address has the same limit', 30, $log_count());
$call('GET', '/categories');
$call('POST', '/customer/lookup', []);
$same('calls with the key are always in the log', [403, 200], array_map(static fn($row) => (int) $row['status_code'], array_slice(AuditLogger::get_logs(), 0, 2)));
$wpdb->query($wpdb->prepare('UPDATE %i SET created_at = %s', $log, gmdate('Y-m-d H:i:s', time() - 61)));
for ($i = 0; $i < 35; $i++) {
    $call('POST', '/customer/lookup', []);
}
$same('refused calls with the key do not use up the limit; a minute later refused calls are written again', 30, $busy());

AuditLogger::write('wcm_test', '203.0.113.7', 200, 3);
$same('log filter by function', 'wcm_test', AuditLogger::get_logs(1, 'wcm_test')[0]['function_slug']);
$same('log filter by status', [401], array_values(array_unique(array_map(static fn($row) => (int) $row['status_code'], AuditLogger::get_logs(50, '', 401)))));
$wpdb->update($wpdb->prefix . DOWABA_AI_AUDIT_TABLE, ['created_at' => gmdate('Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS)], ['function_slug' => 'wcm_test']);
$same('old rows are deleted', true, AuditLogger::purge_old(30) >= 1 && AuditLogger::get_logs(1, 'wcm_test') === []);

update_option('dowaba_ai_api_key_last_used', '2026-06-01 12:00:00');
foreach ([
    '178.105.68.170, 49.13.120.112' => '116.202.235.124, 2a01:4f8:2b02:2d5::2',
    '178.105.68.170,203.0.113.9'    => '203.0.113.9, 116.202.235.124, 2a01:4f8:2b02:2d5::2',
    '203.0.113.9'                   => '203.0.113.9',
    ''                              => '',
] as $before => $after) {
    update_option('dowaba_ai_ip_whitelist', $before);
    \DowabaAI\Installer::install();
    $same("update of the allowed addresses: '$before'", $after, get_option('dowaba_ai_ip_whitelist'));
}
$same('time of the last call from version 0.3', strtotime('2026-06-01 12:00:00'), (int) get_option('dowaba_ai_api_key_last_used'));

// This script runs in WP-CLI. The setup screen must not open here: a redirect ends the command without a message.
// If it does, this script stops and the last line ("functional: ...") is missing. test/http.test.mjs opens it in a browser.
update_option('dowaba_ai_open_setup', 1);
wp_set_current_user(1);
Admin::open_setup_after_activation();
$same('WP-CLI: no redirect, and the setup screen still waits for the browser', '1', (string) get_option('dowaba_ai_open_setup'));
wp_set_current_user(0);

// ================================================================== WooCommerce compatibility

$compatible = \Automattic\WooCommerce\Utilities\FeaturesUtil::get_compatible_features_for_plugin(plugin_basename(DOWABA_AI_PLUGIN_FILE));
$same('declared compatible with HPOS and block checkout', [], array_diff(['custom_order_tables', 'cart_checkout_blocks'], $compatible['compatible']));

// test/run.sh reads debug.log at the end, so the log must be on.
$same('PHP messages are written to debug.log', [true, true], [WP_DEBUG, (bool) WP_DEBUG_LOG]);

echo "functional: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
