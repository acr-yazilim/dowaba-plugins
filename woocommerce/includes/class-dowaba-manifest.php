<?php
namespace DowabaAI;

if (!defined('ABSPATH')) exit;

/**
 * Public list of the functions that this store offers: /wp-json/dowaba/v1/manifest
 *
 * DoWaba reads it once while connecting. It contains the store name, the address and the function
 * definitions. It contains no key and no product, order or customer data.
 *
 * The function names (wcm_*) and the parameters are a contract with DoWaba. Do not rename them.
 */
final class Manifest {

    public static function register_routes(): void {
        register_rest_route(DOWABA_AI_REST_NAMESPACE, '/manifest', [
            'methods'  => 'GET',
            'callback' => [self::class, 'handle'],
            // Public on purpose: DoWaba reads this list before it has a key. See the class comment.
            'permission_callback' => '__return_true',
        ]);
    }

    public static function handle(): \WP_REST_Response {
        $response = new \WP_REST_Response(self::build(), 200);
        $response->header('Cache-Control', 'public, max-age=300');
        return $response;
    }

    public static function build(): array {
        $base_url   = self::base_url();
        $store_name = Catalog::text(get_bloginfo('name')) ?: 'WooCommerce';

        return [
            'schema_version' => '1.0',
            'name'           => 'WooCommerce — ' . $store_name,
            'plugin_version' => DOWABA_AI_VERSION,
            'platform'       => 'woocommerce',
            'connection'     => [
                'type'          => 'http_api',
                'base_url'      => $base_url,
                'auth_type'     => 'bearer',
                'allowed_hosts' => [(string) wp_parse_url($base_url, PHP_URL_HOST)],
            ],
            'functions'      => self::functions(),
        ];
    }

    /**
     * Address of the REST routes. rest_url() also works for stores in a subfolder and for stores with
     * plain permalinks. The option is for stores behind a tunnel or a proxy with another address.
     */
    public static function base_url(): string {
        $override = trim((string) get_option('dowaba_ai_manifest_base_url', ''));
        return $override !== ''
            ? untrailingslashit($override) . '/wp-json/' . DOWABA_AI_REST_NAMESPACE
            : untrailingslashit(rest_url(DOWABA_AI_REST_NAMESPACE));
    }

    private static function functions(): array {
        $string  = ['type' => 'string'];
        $integer = ['type' => 'integer'];

        // DoWaba fills these two values from the signed WhatsApp message. They are not parameters, so the AI
        // cannot write them. Api::person_in_chat() trusts nothing else.
        $identity = ['identity_channel' => '{{user.channel}}', 'identity_phone' => '{{user.phone}}'];
        // An object without properties would make the AI model refuse the whole function list.
        $reason   = ['reason' => $string + ['description' => __('Why you need it, in a few words', 'dowaba-ai-chatbot-for-woocommerce')]];

        return [
            self::define('wcm_product_search', 'GET', '/products', 5000,
                __('Search products', 'dowaba-ai-chatbot-for-woocommerce'),
                __('Lists products by name, SKU or category, with price, stock state and picture. Send buy_url if the customer wants to buy: it opens the checkout of the shop.', 'dowaba-ai-chatbot-for-woocommerce'),
                ['query' => $string, 'limit' => $integer + ['default' => 10, 'maximum' => 50]], ['query'],
                ['q' => '{{arg.query}}', 'limit' => '{{arg.limit}}']
            ),
            self::define('wcm_product_detail', 'GET', '/product/{{arg.product_id}}', 5000,
                __('Product details', 'dowaba-ai-chatbot-for-woocommerce'),
                __('Everything about one product: description, SKU, attributes, pictures and, for a product with options, the variations. Use the product_id of the variation to order it.', 'dowaba-ai-chatbot-for-woocommerce'),
                ['product_id' => $integer], ['product_id']
            ),
            self::define('wcm_product_compare', 'GET', '/compare', 8000,
                __('Compare products', 'dowaba-ai-chatbot-for-woocommerce'),
                __('Shows 2 or 3 products side by side: price, pictures, common and different attributes.', 'dowaba-ai-chatbot-for-woocommerce'),
                ['product_ids' => ['type' => 'array', 'items' => $integer, 'minItems' => 2, 'maxItems' => 3]], ['product_ids'],
                ['ids' => '{{arg.product_ids}}']
            ),
            self::define('wcm_stock_check', 'GET', '/stock', 3000,
                __('Check stock', 'dowaba-ai-chatbot-for-woocommerce'),
                __('Tells whether a product is in stock. "stock" is empty if the shop does not count the items of this product.', 'dowaba-ai-chatbot-for-woocommerce'),
                ['product_id' => $integer, 'sku' => $string], [],
                ['product_id' => '{{arg.product_id}}', 'sku' => '{{arg.sku}}']
            ),
            self::define('wcm_category_list', 'GET', '/categories', 5000,
                __('List categories', 'dowaba-ai-chatbot-for-woocommerce'),
                __('Lists the product categories of the shop. Send parent_id to list the subcategories.', 'dowaba-ai-chatbot-for-woocommerce'),
                ['parent_id' => $integer + ['default' => 0]], [],
                ['parent_id' => '{{arg.parent_id}}']
            ),
            // The next three functions send personal data, so they use POST: the data is in the body and never in the address.
            self::define('wcm_order_status', 'POST', '/order/status', 5000,
                __('Order status', 'dowaba-ai-chatbot-for-woocommerce'),
                __('Shows the state of an order. The order number and the e-mail address of the order must match.', 'dowaba-ai-chatbot-for-woocommerce'),
                ['order_id' => $integer, 'email' => $string], ['order_id', 'email'],
                null, ['order_id' => '{{arg.order_id}}', 'email' => '{{arg.email}}']
            ),
            self::define('wcm_customer_lookup', 'POST', '/customer/lookup', 5000,
                __('Recognize the customer', 'dowaba-ai-chatbot-for-woocommerce'),
                __('First name and last orders of the person who writes now. Works only on WhatsApp, with the proven phone number of the sender. Never ask for a phone number for this.', 'dowaba-ai-chatbot-for-woocommerce'),
                $reason, [], null, $identity
            ),
            self::define('wcm_cart_recover', 'POST', '/cart/recover', 5000,
                __('Recover cart', 'dowaba-ai-chatbot-for-woocommerce'),
                __('Link to the cart that the person who writes now left behind in the shop. Works only on WhatsApp, with the proven phone number of the sender.', 'dowaba-ai-chatbot-for-woocommerce'),
                $reason, [], null, $identity
            ),
            // Every "array" needs "items" and every "object" needs "properties". Without them the AI model
            // refuses the whole function list.
            self::define('wcm_order_preview', 'POST', '/order/preview', 8000,
                __('Preview order', 'dowaba-ai-chatbot-for-woocommerce'),
                __('IMPORTANT: call this BEFORE creating an order. It returns the items, shipping cost and total. Show them to the customer and ask for approval, then call wcm_order_confirm.', 'dowaba-ai-chatbot-for-woocommerce'),
                [
                    'items'    => ['type' => 'array', 'items' => [
                        'type'       => 'object',
                        'properties' => [
                            'product_id' => $integer + ['description' => __('ID of the product. For a product with options: ID of the variation.', 'dowaba-ai-chatbot-for-woocommerce')],
                            'quantity'   => $integer + ['default' => 1],
                        ],
                        'required'   => ['product_id'],
                    ]],
                    'customer' => ['type' => 'object', 'properties' => [
                        'phone'    => $string,
                        'email'    => $string,
                        'name'     => $string,
                        'address'  => $string,
                        'city'     => $string,
                        'state'    => $string + ['description' => __('Province or state', 'dowaba-ai-chatbot-for-woocommerce')],
                        'postcode' => $string,
                    ]],
                ], ['items', 'customer'],
                null, ['items' => '{{arg.items}}', 'customer' => '{{arg.customer}}']
            ),
            self::define('wcm_order_confirm', 'POST', '/order/confirm', 10000,
                __('Confirm order', 'dowaba-ai-chatbot-for-woocommerce'),
                __('IMPORTANT: call this ONLY after the customer approved the preview. A preview is valid for 5 minutes. The answer has a payment link for the customer.', 'dowaba-ai-chatbot-for-woocommerce'),
                ['preview_id' => $string, 'confirmed' => ['type' => 'boolean', 'description' => __('true if the customer approved the preview', 'dowaba-ai-chatbot-for-woocommerce')]], ['preview_id', 'confirmed'],
                null, ['preview_id' => '{{arg.preview_id}}', 'confirmed' => '{{arg.confirmed}}']
            ),
        ];
    }

    private static function define(string $slug, string $method, string $path, int $timeout_ms, string $name, string $description, array $properties, array $required = [], ?array $query = null, ?array $body = null): array {
        $http = [
            'method'       => $method,
            'url_template' => '{{connection.base_url}}' . $path,
            'timeout_ms'   => $timeout_ms,
        ];
        if ($query !== null) {
            $http['query_template'] = $query;
        }
        if ($body !== null) {
            $http['body_template'] = $body;
        }
        if ($slug === 'wcm_product_search') {
            $http['response'] = ['data_path' => 'data', 'fields' => [
                'product_id', 'name', 'type', 'price', 'price_max', 'original_price', 'currency', 'stock', 'in_stock', 'url', 'buy_url', 'thumb', 'cover',
            ]];
        }

        $parameters = ['type' => 'object', 'properties' => $properties];
        if ($required) {
            $parameters['required'] = $required;
        }

        return [
            'slug'          => $slug,
            'name'          => $name,
            'description'   => $description,
            'auto_activate' => true,
            'scope'         => ScopeGuard::FUNCTION_SCOPES[$slug],
            'parameters'    => $parameters,
            'http_config'   => $http,
        ];
    }
}
