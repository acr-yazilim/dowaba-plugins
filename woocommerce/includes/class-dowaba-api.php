<?php
namespace DowabaAI;

if (!defined('ABSPATH')) exit;

/**
 * The 10 functions that the DoWaba chatbot can call: /wp-json/dowaba/v1/...
 *
 * Every request goes through the same steps:
 *   1. permit()  checks the key, the allowed addresses and the scope (read or write).
 *   2. run()     calls the function below, writes the log and builds the answer.
 *
 * Each function returns [HTTP status, answer].
 */
final class Api {

    /** Far above every real order; larger numbers would only break the total. */
    private const MAX_QUANTITY = 1000000;

    /** More accounts than this with the same last digits: the search is given up and nobody is chosen. */
    private const MAX_CANDIDATES = 200;

    /** method, path, function in this class, name in the manifest */
    private const ROUTES = [
        ['GET',  '/products',               'products',        'wcm_product_search'],
        ['GET',  '/product/(?P<id>\d+)',    'product',         'wcm_product_detail'],
        ['GET',  '/compare',                'compare',         'wcm_product_compare'],
        ['GET',  '/stock',                  'stock',           'wcm_stock_check'],
        ['GET',  '/categories',             'categories',      'wcm_category_list'],
        // POST, although they only read: an e-mail address or a phone number in the address of a request
        // would be written to the access log of the server.
        ['POST', '/order/status',           'order_status',    'wcm_order_status'],
        ['POST', '/customer/lookup',        'customer_lookup', 'wcm_customer_lookup'],
        ['POST', '/cart/recover',           'cart_recover',    'wcm_cart_recover'],
        ['POST', '/order/preview',          'order_preview',   'wcm_order_preview'],
        ['POST', '/order/confirm',          'order_confirm',   'wcm_order_confirm'],
    ];

    /** Decisions of permit() for the current request. */
    private static ?\WeakMap $decisions = null;

    public static function register_routes(): void {
        foreach (self::ROUTES as [$method, $path, $function, $slug]) {
            register_rest_route(DOWABA_AI_REST_NAMESPACE, $path, [
                'methods'             => $method,
                'permission_callback' => static fn(\WP_REST_Request $request) => self::permit($request, $slug),
                'callback'            => static fn(\WP_REST_Request $request) => self::run($request, $slug, $function),
            ]);
        }
    }

    /**
     * @return true|\WP_Error
     */
    private static function permit(\WP_REST_Request $request, string $slug) {
        // WordPress calls this twice per request: before the function and again for the "Allow" header.
        // The answer is remembered, so a refused call is logged once.
        self::$decisions ??= new \WeakMap();
        if (isset(self::$decisions[$request])) {
            return self::$decisions[$request];
        }

        // The answers can contain order data. Page cache plugins must never store them.
        \WC_Cache_Helper::set_nocache_constants();
        if (!headers_sent()) {
            nocache_headers();
        }

        $check = Auth::verify($request);
        $ip    = $check['client_ip'];
        if (!$check['success']) {
            AuditLogger::write_refused($slug, $ip, $check['status'], $check['error']);
        } else {
            $check = ScopeGuard::check(ScopeGuard::FUNCTION_SCOPES[$slug]);
            if ($check['error'] === null) {
                return self::$decisions[$request] = true;
            }
            AuditLogger::write($slug, $ip, $check['status'], 0, $check['error']);
        }

        return self::$decisions[$request] = new \WP_Error('dowaba_ai_refused', $check['error'], ['status' => $check['status']]);
    }

    private static function run(\WP_REST_Request $request, string $slug, string $function): \WP_REST_Response {
        $start = microtime(true);

        try {
            [$status, $body] = self::$function($request);
        } catch (\Throwable $e) {
            // The details stay in the shop's own log (WooCommerce > Status > Logs).
            wc_get_logger()->error($slug . ': ' . $e->getMessage(), ['source' => 'dowaba-ai']);
            [$status, $body] = [500, ['error' => 'the shop could not complete this request']];
        }

        $duration = (int) round((microtime(true) - $start) * 1000);
        AuditLogger::write($slug, Auth::client_ip(), $status, $duration, $status >= 400 ? (string) ($body['error'] ?? '') : null);

        $response = new \WP_REST_Response($body, $status);
        $response->header('X-Dowaba-Duration', (string) $duration);
        return $response;
    }

    // ------------------------------------------------------------------ products

    private static function products(\WP_REST_Request $request): array {
        $query = self::text($request->get_param('q'));
        if ($query === '') {
            return [400, ['error' => 'q parameter required']];
        }

        $limit = max(1, min(50, (int) $request->get_param('limit') ?: 10));
        $data  = array_map([Catalog::class, 'shape'], Catalog::search($query, $limit));

        return [200, ['data' => $data, 'count' => count($data), 'query' => $query]];
    }

    private static function product(\WP_REST_Request $request): array {
        $id      = (int) $request->get_param('id');
        $product = Catalog::find($id);

        return $product
            ? [200, ['data' => Catalog::details($product)]]
            : [404, ['error' => 'product not found', 'product_id' => $id]];
    }

    private static function compare(\WP_REST_Request $request): array {
        // Accepts ids=1,2 and ids[]=1&ids[]=2 and ids=[1,2].
        $ids = $request->get_param('ids');
        preg_match_all('/\d+/', is_array($ids) ? implode(',', array_map([self::class, 'text'], $ids)) : self::text($ids), $matches);
        $ids = array_values(array_unique(array_filter(array_map('absint', $matches[0]))));
        if (count($ids) < 2 || count($ids) > 3) {
            return [400, ['error' => 'ids must contain 2 or 3 unique product IDs', 'received' => $ids]];
        }

        $rows   = [];
        $values = []; // attribute name => [product ID => value]
        foreach (array_filter(array_map([Catalog::class, 'find'], $ids)) as $product) {
            $attributes = Catalog::attributes($product);
            foreach ($attributes as $name => $value) {
                $values[$name][$product->get_id()] = $value;
            }
            $rows[] = Catalog::shape($product) + ['attributes' => $attributes];
        }
        if (count($rows) < 2) {
            return [404, ['error' => 'not enough valid products']];
        }

        $is_common = static fn(array $v): bool => count($v) === count($rows) && count(array_unique($v)) === 1;
        $common    = array_filter($values, $is_common);
        $prices    = array_filter(array_column($rows, 'price'), 'is_float');

        return [200, ['data' => [
            'products'           => $rows,
            'common_attributes'  => (object) array_map('reset', $common),
            'unique_differences' => (object) array_diff_key($values, $common),
            'price_range'        => ['min' => $prices ? min($prices) : null, 'max' => $prices ? max($prices) : null],
        ]]];
    }

    private static function stock(\WP_REST_Request $request): array {
        $product = Catalog::find((int) $request->get_param('product_id'))
            ?? Catalog::find_by_sku(self::text($request->get_param('sku')));
        if (!$product) {
            return [404, ['error' => 'product not found']];
        }

        return [200, ['data' => [
            'product_id' => $product->get_id(),
            'name'       => Catalog::text($product->get_name()),
            'sku'        => $product->get_sku(),
            'stock'      => Catalog::stock($product),
            'in_stock'   => $product->is_in_stock(),
        ]]];
    }

    private static function categories(\WP_REST_Request $request): array {
        $parent = absint($request->get_param('parent_id'));
        $terms  = get_terms(['taxonomy' => 'product_cat', 'parent' => $parent, 'hide_empty' => false]);
        if (is_wp_error($terms)) {
            return [500, ['error' => 'categories could not be read']];
        }

        $data = array_map(static fn(\WP_Term $term): array => [
            'category_id' => $term->term_id,
            'name'        => Catalog::text($term->name),
            'parent_id'   => $term->parent,
            'count'       => $term->count,
        ], $terms);

        return [200, ['data' => $data, 'count' => count($data), 'parent_id' => $parent]];
    }

    // ------------------------------------------------------------------ orders and customers

    /** The order number alone is not enough: numbers are easy to guess. The e-mail address must match too. */
    private static function order_status(\WP_REST_Request $request): array {
        $body     = self::body($request);
        $order_id = absint(self::text($body['order_id'] ?? ''));
        $email    = strtolower(self::text($body['email'] ?? ''));
        if (!$order_id || $email === '') {
            return [400, ['error' => 'order_id and email required']];
        }

        // Order numbers can be guessed; the e-mail address is the proof. Version 0.3 wrote one fixed address into every
        // order without e-mail (guest@dowaba.local), so that address proves nothing.
        $order = str_ends_with($email, '@dowaba.local') ? null : wc_get_order($order_id);
        if (!$order instanceof \WC_Order || strtolower($order->get_billing_email()) !== $email) {
            return [404, ['error' => 'order not found']];
        }

        return [200, ['data' => self::shape_order($order) + [
            'status'           => $order->get_status(),
            'status_label'     => Catalog::text(wc_get_order_status_name($order->get_status())),
            'modified_at'      => $order->get_date_modified()?->date('c'),
            'shipping_city'    => $order->get_shipping_city(),
            'shipping_country' => $order->get_shipping_country(),
        ]]];
    }

    /** Greets a returning customer: first name and last orders of the person who writes now. */
    private static function customer_lookup(\WP_REST_Request $request): array {
        $person = self::person_in_chat($request);
        if (is_array($person)) {
            return $person;
        }

        $orders = wc_get_orders([
            'type'        => 'shop_order',
            'customer_id' => $person->ID,
            'limit'       => 5,
            'orderby'     => 'date',
            'order'       => 'DESC',
        ]);

        return [200, ['data' => [
            'first_name'     => $person->first_name,
            'customer_since' => $person->user_registered,
            'recent_orders'  => array_map([self::class, 'shape_order'], $orders),
        ]]];
    }

    /** Gives a link to the cart that WooCommerce saved for the person who writes now. */
    private static function cart_recover(\WP_REST_Request $request): array {
        $person = self::person_in_chat($request);
        if (is_array($person)) {
            return $person;
        }
        $saved = get_user_meta($person->ID, '_woocommerce_persistent_cart_' . get_current_blog_id(), true);

        $items      = [];
        $quantities = [];
        foreach ((array) ($saved['cart'] ?? []) as $line) {
            $product = Catalog::find((int) (($line['variation_id'] ?? 0) ?: ($line['product_id'] ?? 0)));
            if ($product && $product->is_in_stock()) {
                $quantity = max(1, (int) ($line['quantity'] ?? 1));
                $quantities[$product->get_id()] = $quantity;
                $items[] = ['product_id' => $product->get_id(), 'name' => Catalog::text($product->get_name()), 'quantity' => $quantity];
            }
        }
        if (!$items) {
            return [404, ['error' => 'no_saved_cart', 'message' => 'This customer has no saved cart.']];
        }

        return [200, ['data' => [
            // Older WooCommerce versions have no checkout links. There the customer logs in to see the cart.
            'recover_link' => Catalog::checkout_link($quantities) ?? wc_get_cart_url(),
            'items'        => $items,
        ]]];
    }

    // ------------------------------------------------------------------ creating an order: preview, then confirm

    private static function order_preview(\WP_REST_Request $request): array {
        $body  = self::body($request);
        $items = is_array($body['items'] ?? null) ? $body['items'] : [];
        if (!$items) {
            return [400, ['error' => 'items array required']];
        }
        if (count($items) > 50) {
            return [400, ['error' => 'too many items (max 50)']];
        }

        $quantities = [];
        foreach (array_values($items) as $index => $item) {
            $product_id = is_array($item) ? absint($item['product_id'] ?? 0) : 0;
            if (!$product_id) {
                return [400, ['error' => "items[$index].product_id required"]];
            }
            $quantity = max(1, (int) ($item['quantity'] ?? 1));
            if ($quantity > self::MAX_QUANTITY) {
                return [400, ['error' => "items[$index].quantity is too large"]];
            }
            $quantities[$product_id] = ($quantities[$product_id] ?? 0) + $quantity;
        }

        $customer = StoreCart::normalize_customer(is_array($body['customer'] ?? null) ? $body['customer'] : []);
        if ($customer['phone'] === '' && $customer['email'] === '') {
            return [400, ['error' => 'customer.phone or customer.email required']];
        }

        $problem = StoreCart::fill($quantities, $customer);
        if ($problem) {
            return [$problem['status'], $problem['body']];
        }

        $summary    = StoreCart::summary();
        $preview_id = OrderPreview::generate_id();
        OrderPreview::store($preview_id, [
            'quantities' => $quantities,
            'customer'   => $customer,
            'total'      => $summary['total'],
            'currency'   => $summary['currency'],
        ]);

        return [200, [
            'preview_id'         => $preview_id,
            'expires_at'         => gmdate('c', time() + DOWABA_AI_PREVIEW_TTL),
            'expires_in_seconds' => DOWABA_AI_PREVIEW_TTL,
            'summary'            => $summary + [
                'customer' => array_intersect_key($customer, array_flip(['name', 'phone', 'email', 'address', 'city'])),
            ],
            'note'               => __('For the AI: show this summary to the customer and ask for approval. After the approval call wcm_order_confirm.', 'dowaba-ai-chatbot-for-woocommerce'),
        ]];
    }

    private static function order_confirm(\WP_REST_Request $request): array {
        $body       = self::body($request);
        $preview_id = self::text($body['preview_id'] ?? '');
        if (!OrderPreview::is_valid_id($preview_id)) {
            return [400, ['error' => 'invalid preview_id format']];
        }
        if (!filter_var($body['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return [400, ['error' => 'confirmed must be true']];
        }

        $new_preview = __('For the AI: call wcm_order_preview again and ask the customer for a new approval.', 'dowaba-ai-chatbot-for-woocommerce');

        $preview = OrderPreview::consume($preview_id);
        if (!$preview) {
            return [410, ['error' => 'preview_id expired or already consumed', 'note' => $new_preview]];
        }

        $problem = StoreCart::fill($preview['quantities'], $preview['customer']);
        if ($problem) {
            return [$problem['status'], $problem['body'] + ['note' => $new_preview]];
        }

        // The customer approved one exact amount. If a price changed since then, no order is created.
        $summary = StoreCart::summary();
        if ($summary['currency'] !== $preview['currency'] || abs($summary['total'] - $preview['total']) >= 0.005) {
            return [409, [
                'error'          => 'the total has changed since the preview',
                'approved_total' => $preview['total'],
                'current_total'  => $summary['total'],
                'currency'       => $summary['currency'],
                'note'           => $new_preview,
            ]];
        }

        $order = StoreCart::create_order($preview['customer']);

        return [200, [
            'data' => [
                'order_id'    => $order->get_id(),
                'status'      => $order->get_status(),
                'payment_url' => $order->needs_payment() ? $order->get_checkout_payment_url() : null,
                'total'       => (float) $order->get_total(),
                'currency'    => $order->get_currency(),
            ],
            'note' => __('For the AI: tell the customer the order number and send payment_url. The customer chooses the payment method there.', 'dowaba-ai-chatbot-for-woocommerce'),
        ]];
    }

    // ------------------------------------------------------------------ helpers

    /** Fields of a POST request. Parameters in the address of the request are not read. */
    private static function body(\WP_REST_Request $request): array {
        $body = $request->get_json_params() ?: $request->get_body_params();
        return is_array($body) ? $body : [];
    }

    /** @param mixed $value */
    private static function text($value): string {
        return is_scalar($value) ? sanitize_text_field((string) $value) : '';
    }

    private static function shape_order(\WC_Order $order): array {
        return [
            'order_id'   => $order->get_id(),
            'total'      => (float) $order->get_total(),
            'currency'   => $order->get_currency(),
            'created_at' => $order->get_date_created()?->date('c'),
        ];
    }

    // ------------------------------------------------------------------ the person in the chat

    /**
     * The registered customer who writes now, or the answer that explains why there is none.
     *
     * A phone number or an e-mail address that somebody types in a chat proves nothing: everybody can type the
     * number of another person. So these fields are not read at all.
     *
     * @return \WP_User|array
     */
    private static function person_in_chat(\WP_REST_Request $request) {
        $phone = self::verified_phone($request);
        if ($phone === '') {
            return [403, [
                'error'   => 'identity_not_verified',
                'message' => 'Customer data is available only on WhatsApp, where the phone number of the sender is proven. For one order, ask for the order number and the e-mail address of the order and call wcm_order_status.',
            ]];
        }

        return self::find_customer($phone) ?? [404, [
            'error'   => 'customer_not_found',
            'message' => 'No single customer account has this WhatsApp number. Continue as with a new customer.',
        ]];
    }

    /**
     * WhatsApp number of the person who writes, or an empty string.
     *
     * DoWaba fills both fields from the signed WhatsApp message ({{user.channel}} and {{user.phone}} in the
     * manifest). The AI cannot write them. In other channels a number is only a typed text or a caller ID,
     * which can be faked.
     */
    private static function verified_phone(\WP_REST_Request $request): string {
        $body = self::body($request);
        return self::text($body['identity_channel'] ?? '') === 'whatsapp'
            ? Phone::digits(self::text($body['identity_phone'] ?? ''))
            : '';
    }

    /** If two accounts have the number, nobody is chosen. */
    private static function find_customer(string $verified_phone): ?\WP_User {
        if (strlen($verified_phone) < Phone::MIN_DIGITS) {
            return null;
        }

        // The database finds the numbers with the same last digits. Phone::matches() then compares completely.
        // In a short number the last digits must not reach into the country code (3 digits at most): the second
        // account with the number would not be found.
        $ending     = substr($verified_phone, -min(7, strlen($verified_phone) - 3));
        $candidates = get_users([
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- meta_key has an index; only billing_phone rows are read.
            'meta_query' => [[
                'key'     => 'billing_phone',
                'value'   => implode('[^0-9]*', str_split($ending)) . '[^0-9]*$',
                'compare' => 'REGEXP',
            ]],
            'number'     => self::MAX_CANDIDATES + 1,
        ]);
        if (count($candidates) > self::MAX_CANDIDATES) {
            return null;
        }

        $found = array_filter($candidates, static function (\WP_User $user) use ($verified_phone): bool {
            // Without a country the store's own country is not assumed: "0532..." could then become the number
            // of a stranger. Only a number with "+" can match.
            $country = (string) get_user_meta($user->ID, 'billing_country', true);
            return Phone::matches(
                $verified_phone,
                (string) get_user_meta($user->ID, 'billing_phone', true),
                Phone::country_code(WC()->countries->get_country_calling_code($country))
            );
        });
        return count($found) === 1 ? reset($found) : null;
    }
}
