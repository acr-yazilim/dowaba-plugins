<?php
/**
 * Fills the test store with products, shipping zones, a tax rate and one customer.
 * Run by test/run.sh with "wp eval-file". It deletes everything in the test store first.
 */
if (!defined('ABSPATH') || !str_contains(home_url(), '//localhost:8090')) {
    exit("Only for the local test store.\n");
}
require_once ABSPATH . 'wp-admin/includes/user.php';

// ---- start from an empty store
foreach (get_posts(['post_type' => ['product', 'product_variation'], 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids']) as $id) {
    wp_delete_post($id, true);
}
foreach (wc_get_orders(['limit' => -1, 'status' => 'any']) as $order) {
    $order->delete(true);
}
foreach (WC_Shipping_Zones::get_zones() as $zone) {
    WC_Shipping_Zones::delete_zone($zone['id']);
}
foreach (get_users(['role' => 'customer']) as $user) {
    wp_delete_user($user->ID);
}
foreach (WC_Tax::get_rates_for_tax_class('') as $rate) {
    WC_Tax::_delete_tax_rate($rate->tax_rate_id);
}

// ---- shop settings: prices are entered and shown with 20% tax
update_option('woocommerce_default_country', 'TR:TR34');
update_option('woocommerce_currency', 'TRY');
update_option('woocommerce_calc_taxes', 'yes');
update_option('woocommerce_prices_include_tax', 'yes');
update_option('woocommerce_tax_display_shop', 'incl');
update_option('woocommerce_tax_display_cart', 'incl');
update_option('woocommerce_coming_soon', 'no');
update_option('woocommerce_cod_settings', ['enabled' => 'yes', 'title' => 'Cash on delivery']);
WC_Tax::_insert_tax_rate(['tax_rate_country' => 'TR', 'tax_rate' => '20.0000', 'tax_rate_name' => 'KDV', 'tax_rate_priority' => 1, 'tax_rate_shipping' => 1, 'tax_rate_class' => '']);

// ---- shipping: Istanbul 20 + tax, rest of Turkey 40 + tax and free from 500, other countries none
$zones = [
    'Istanbul' => [['TR:TR34', 'state'], ['flat_rate' => ['title' => 'Istanbul courier', 'cost' => '20', 'tax_status' => 'taxable']]],
    'Turkey'   => [['TR', 'country'], [
        'free_shipping' => ['title' => 'Free delivery', 'requires' => 'min_amount', 'min_amount' => '500'],
        'flat_rate'     => ['title' => 'Courier', 'cost' => '40', 'tax_status' => 'taxable'],
    ]],
];
foreach ($zones as $name => [$location, $methods]) {
    $zone = new WC_Shipping_Zone();
    $zone->set_zone_name($name);
    $zone->add_location(...$location);
    $zone->save();
    foreach ($methods as $method => $settings) {
        $instance = $zone->add_shipping_method($method);
        update_option("woocommerce_{$method}_{$instance}_settings", $settings);
    }
}
WC_Cache_Helper::get_transient_version('shipping', true);

// ---- products
$category = term_exists('Mutfak & Banyo', 'product_cat') ?: wp_insert_term('Mutfak & Banyo', 'product_cat');

$color_id = wc_attribute_taxonomy_id_by_name('color') ?: wc_create_attribute(['name' => 'Color', 'slug' => 'color']);
register_taxonomy('pa_color', ['product']);
$colors = [];
foreach (['Red', 'Blue'] as $color) {
    $term = term_exists($color, 'pa_color') ?: wp_insert_term($color, 'pa_color');
    $colors[$color] = (int) $term['term_id'];
}
$color_attribute = static function (array $terms) use ($color_id): WC_Product_Attribute {
    $attribute = new WC_Product_Attribute();
    $attribute->set_id($color_id);
    $attribute->set_name('pa_color');
    $attribute->set_options($terms);
    $attribute->set_visible(true);
    return $attribute;
};

$make = static function (WC_Product $product, array $props): int {
    $product->set_props($props + ['status' => 'publish', 'catalog_visibility' => 'visible']);
    return $product->save();
};

$ids = [];
$ids['cup'] = $make(new WC_Product_Simple(), ['name' => 'Kahve Fincanı', 'sku' => 'KF-1', 'regular_price' => '100', 'manage_stock' => true, 'stock_quantity' => 5,
    'category_ids' => [(int) $category['term_id']], 'attributes' => [$color_attribute(array_values($colors))], 'description' => '<p>Porselen &amp; el yapımı</p>']);
$ids['glass'] = $make(new WC_Product_Simple(), ['name' => 'Çay Bardağı & Tabağı', 'sku' => 'CB-1', 'regular_price' => '200', 'sale_price' => '150',
    'category_ids' => [(int) $category['term_id']], 'attributes' => [$color_attribute([$colors['Red']])]]);
$ids['sold_out']  = $make(new WC_Product_Simple(), ['name' => 'Tükenen Tepsi', 'regular_price' => '80', 'stock_status' => 'outofstock']);
$ids['virtual']   = $make(new WC_Product_Simple(), ['name' => 'Hediye Çeki', 'regular_price' => '50', 'virtual' => true]);
$ids['draft']     = $make(new WC_Product_Simple(), ['name' => 'Gizli Taslak Fincan', 'sku' => 'GIZLI-1', 'regular_price' => '10', 'status' => 'draft']);
$ids['private']   = $make(new WC_Product_Simple(), ['name' => 'Gizli Özel Fincan', 'regular_price' => '10', 'status' => 'private']);
$ids['password']  = $make(new WC_Product_Simple(), ['name' => 'Gizli Parolalı Fincan', 'regular_price' => '10', 'post_password' => 'x']);
$ids['hidden']    = $make(new WC_Product_Simple(), ['name' => 'Listelenmeyen Fincan', 'sku' => 'LF-1', 'regular_price' => '10', 'catalog_visibility' => 'hidden']);
$ids['no_price']  = $make(new WC_Product_Simple(), ['name' => 'Fiyatsız Vazo']);

// ---- many products that visitors do not find, and one that they do: it comes last in the search and in the category
$lamps = term_exists('Aydinlatma', 'product_cat') ?: wp_insert_term('Aydinlatma', 'product_cat');
$ids['lamp'] = $make(new WC_Product_Simple(), ['name' => 'Masa lambası 9', 'regular_price' => '10', 'category_ids' => [(int) $lamps['term_id']], 'date_created' => '2020-01-01']);
foreach (['catalog', 'catalog', 'hidden', 'hidden', 'password', 'password', 'password', 'password'] as $number => $kind) {
    $make(new WC_Product_Simple(), ['name' => "Masa lambası $number", 'regular_price' => '10', 'category_ids' => [(int) $lamps['term_id']]]
        + ($kind === 'password' ? ['post_password' => 'x'] : ['catalog_visibility' => $kind]));
}

$size = new WC_Product_Attribute();
$size->set_name('Size');
$size->set_options(['S', 'M']);
$size->set_visible(true);
$size->set_variation(true);
$ids['shirt'] = $make(new WC_Product_Variable(), ['name' => 'Tişört', 'attributes' => [$size]]);
foreach (['S' => '300', 'M' => '350'] as $option => $price) {
    $ids['shirt_' . strtolower($option)] = $make(new WC_Product_Variation(), ['parent_id' => $ids['shirt'], 'attributes' => ['size' => $option], 'regular_price' => $price]);
}
WC_Product_Variable::sync($ids['shirt']);
$ids['hidden_shirt']   = $make(new WC_Product_Variable(), ['name' => 'Listelenmeyen Tişört', 'attributes' => [$size], 'catalog_visibility' => 'hidden']);
$ids['hidden_shirt_s'] = $make(new WC_Product_Variation(), ['parent_id' => $ids['hidden_shirt'], 'attributes' => ['size' => 'S'], 'sku' => 'LT-S', 'regular_price' => '300']);
WC_Product_Variable::sync($ids['hidden_shirt']);

// ---- a customer with one order and a cart that was left behind
$customer = wc_create_new_customer('ayse@example.com', 'ayse', wp_generate_password(), ['first_name' => 'Ayşe', 'last_name' => 'Yılmaz']);
update_user_meta($customer, 'billing_phone', '0532 123 45 67');
update_user_meta($customer, 'billing_country', 'TR');
update_user_meta($customer, '_woocommerce_persistent_cart_1', ['cart' => [
    'a' => ['product_id' => $ids['cup'], 'variation_id' => 0, 'quantity' => 2],
    'b' => ['product_id' => $ids['shirt'], 'variation_id' => $ids['shirt_m'], 'quantity' => 1],
    'c' => ['product_id' => $ids['draft'], 'variation_id' => 0, 'quantity' => 1],
    'd' => ['product_id' => $ids['hidden'], 'variation_id' => 0, 'quantity' => 1],
    'e' => ['product_id' => $ids['hidden_shirt'], 'variation_id' => $ids['hidden_shirt_s'], 'quantity' => 1],
]]);
$order = wc_create_order(['customer_id' => $customer]);
$order->add_product(wc_get_product($ids['glass']), 1);
$order->set_billing_email('ayse@example.com');
$order->calculate_totals();
$order->set_status('completed');
$ids['order']    = $order->save();
$ids['customer'] = $customer;

// ---- a landline in Italy, and one short number in Austria that two accounts typed in two ways
foreach ([['ida', '0331 1234567', 'IT'], ['jan', '+43 1 51234', 'AT'], ['kai', '01 51234', 'AT']] as [$name, $phone, $country]) {
    $id = wc_create_new_customer("$name@example.com", $name, wp_generate_password(), ['first_name' => ucfirst($name)]);
    update_user_meta($id, 'billing_phone', $phone);
    update_user_meta($id, 'billing_country', $country);
}

// ---- connect the plugin the way the "Connect" button does
$key = \DowabaAI\Auth::generate_key();
update_option('dowaba_ai_status', 1);
update_option('dowaba_ai_scope_read', 1);
update_option('dowaba_ai_scope_write', 1);
update_option('dowaba_ai_ip_whitelist', '');

echo wp_json_encode(['key' => $key, 'ids' => $ids]), "\n";
