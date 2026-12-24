<?php
/**
 * Plugin Name:          DoWaba AI Chatbot for WooCommerce
 * Plugin URI:           https://github.com/acr-yazilim/dowaba-plugins/tree/main/woocommerce
 * Description:          AI chatbot that answers customers with your live products, prices and stock, and takes orders after the customer approves.
 * Version:              0.4.2
 * Requires at least:    6.5
 * Requires PHP:         8.0
 * Requires Plugins:     woocommerce
 * Author:               DoWaba
 * Author URI:           https://dowaba.com
 * License:              MIT
 * License URI:          https://opensource.org/licenses/MIT
 * Text Domain:          dowaba-ai-chatbot-for-woocommerce
 * Domain Path:          /languages
 * WC requires at least: 9.0
 * WC tested up to:      11.4
 *
 * @package DowabaAI
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Versions up to 0.3.1 were installed from GitHub into the folder "dowaba-ai".
 * Both copies use the same class names, so running them together would stop the site.
 * This copy stays idle until the old one is deactivated.
 */
$dowaba_ai_active_plugins = array_merge(
    (array) get_option('active_plugins', []),
    array_keys((array) get_site_option('active_sitewide_plugins', []))
);
if (in_array('dowaba-ai/dowaba-ai.php', $dowaba_ai_active_plugins, true)) {
    add_action('admin_notices', static function () {
        echo '<div class="notice notice-warning"><p>'
            . esc_html__('An older DoWaba AI plugin is still active. Deactivate and delete "DoWaba AI — Sell on WhatsApp, Instagram & TikTok" to start using DoWaba AI Chatbot for WooCommerce. Then connect your store again.', 'dowaba-ai-chatbot-for-woocommerce')
            . '</p></div>';
    });
    return;
}

define('DOWABA_AI_VERSION', '0.4.2');
define('DOWABA_AI_PLUGIN_FILE', __FILE__);
define('DOWABA_AI_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('DOWABA_AI_PLUGIN_URL', plugin_dir_url(__FILE__));
define('DOWABA_AI_REST_NAMESPACE', 'dowaba/v1');
define('DOWABA_AI_AUDIT_TABLE', 'dowaba_audit');
define('DOWABA_AI_PREVIEW_TTL', 300); // An order preview is valid for 5 minutes.

// WordPress 6.8 and later find the folder "languages" of a plugin by themselves. Older versions need this line.
if (version_compare($GLOBALS['wp_version'], '6.8', '<')) {
    $GLOBALS['wp_textdomain_registry']->set_custom_path('dowaba-ai-chatbot-for-woocommerce', DOWABA_AI_PLUGIN_DIR . 'languages');
}

require_once DOWABA_AI_PLUGIN_DIR . 'includes/class-dowaba-installer.php';

register_activation_hook(__FILE__, [\DowabaAI\Installer::class, 'activate']);

// Tell WooCommerce that the plugin works with High-Performance Order Storage and the block checkout.
add_action('before_woocommerce_init', static function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

// Priority 20: WooCommerce is loaded before this runs.
add_action('plugins_loaded', static function () {
    if (!class_exists('WooCommerce')) {
        return; // "Requires Plugins" already tells the user what is missing.
    }

    foreach (['auth', 'scope-guard', 'audit-logger', 'order-preview', 'phone', 'catalog', 'store-cart', 'manifest', 'api'] as $dowaba_ai_file) {
        require_once DOWABA_AI_PLUGIN_DIR . 'includes/class-dowaba-' . $dowaba_ai_file . '.php';
    }

    add_action('rest_api_init', [\DowabaAI\Manifest::class, 'register_routes']);
    add_action('rest_api_init', [\DowabaAI\Api::class, 'register_routes']);

    if (is_admin()) {
        require_once DOWABA_AI_PLUGIN_DIR . 'includes/class-dowaba-admin.php';
        \DowabaAI\Admin::init();
    }
}, 20);
