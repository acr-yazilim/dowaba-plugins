<?php
namespace DowabaAI;

if (!defined('ABSPATH')) exit;

/**
 * A cart that lives only during one request.
 *
 * The preview must show the amount that the shop will really charge. So the plugin does not calculate
 * prices itself. It fills a normal WooCommerce cart, and WooCommerce applies the shop's own rules:
 * shipping zones, free shipping limit, tax, stock and discount plugins.
 */
final class StoreCart {

    /**
     * Fills the cart. Nothing is saved: the session class below keeps the data in memory.
     *
     * @param array<int, int>       $quantities product ID => quantity
     * @param array<string, string> $customer   result of normalize_customer()
     * @return array{status: int, body: array}|null the reason why the order is not possible, or null if it is
     */
    public static function fill(array $quantities, array $customer): ?array {
        self::start_empty_cart($customer);

        $stock_issues = [];
        foreach ($quantities as $product_id => $quantity) {
            $product = Catalog::find($product_id);
            if (!$product) {
                return self::problem(404, ['error' => 'product not found', 'product_id' => $product_id]);
            }
            if ($product->is_type('variable')) {
                return self::problem(400, [
                    'error'      => 'choose one of the variations and send its product_id',
                    'product_id' => $product_id,
                    'variations' => Catalog::variations($product),
                ]);
            }
            if (!$product->is_in_stock() || !$product->has_enough_stock($quantity)) {
                $stock_issues[] = [
                    'product_id'      => $product_id,
                    'name'            => Catalog::text($product->get_name()),
                    'requested_qty'   => $quantity,
                    'available_stock' => $product->is_in_stock() ? Catalog::stock($product) : 0,
                ];
                continue;
            }

            $is_variation = $product->is_type('variation');
            $added = WC()->cart->add_to_cart(
                $is_variation ? $product->get_parent_id() : $product_id,
                $quantity,
                $is_variation ? $product_id : 0,
                $is_variation ? $product->get_variation_attributes() : []
            );
            if (!$added) {
                return self::problem(409, [
                    'error'      => self::cart_error() ?: 'this product cannot be ordered here',
                    'product_id' => $product_id,
                    'url'        => $product->get_permalink(),
                ]);
            }
        }
        if ($stock_issues) {
            return self::problem(409, ['error' => 'insufficient stock', 'stock_issues' => $stock_issues]);
        }

        WC()->cart->calculate_totals();

        return self::shipping_problem($customer);
    }

    /** Amounts of the filled cart, with tax: what the customer pays. */
    public static function summary(): array {
        $cart  = WC()->cart;
        $items = [];
        foreach ($cart->get_cart() as $line) {
            $product    = $line['data'];
            $line_total = (float) $line['line_total'] + (float) $line['line_tax'];
            $items[]    = [
                'product_id' => $product->get_id(),
                'name'       => Catalog::text($product->get_name()),
                'sku'        => $product->get_sku(),
                'quantity'   => $line['quantity'],
                'unit_price' => self::money($line_total / max(1, $line['quantity'])),
                'line_total' => self::money($line_total),
                'stock'      => Catalog::stock($product),
            ];
        }

        $total    = (float) $cart->get_total('edit');
        $shipping = (float) $cart->get_shipping_total() + (float) $cart->get_shipping_tax();
        $fees     = (float) $cart->get_fee_total() + (float) $cart->get_fee_tax();

        return [
            'items'           => $items,
            'subtotal'        => self::money($total - $shipping - $fees),
            'shipping_cost'   => self::money($shipping),
            'shipping_method' => self::shipping_label(),
            'fees'            => self::money($fees),
            'tax_included'    => self::money((float) $cart->get_total_tax()),
            'total'           => self::money($total),
            'currency'        => get_woocommerce_currency(),
        ];
    }

    /** Turns the filled cart into an unpaid order. WooCommerce copies the lines, shipping and tax itself. */
    public static function create_order(array $customer): \WC_Order {
        $address = [
            'first_name' => $customer['first_name'],
            'last_name'  => $customer['last_name'],
            'address_1'  => $customer['address'],
            'city'       => $customer['city'],
            'state'      => $customer['state'],
            'postcode'   => $customer['postcode'],
            'country'    => $customer['country'],
        ];

        $order = new \WC_Order();
        $order->set_created_via('dowaba-ai');
        $order->set_currency(get_woocommerce_currency());
        $order->set_prices_include_tax(wc_prices_include_tax());
        $order->set_address($address + ['phone' => $customer['phone'], 'email' => $customer['email']], 'billing');
        $order->set_address($address, 'shipping');
        WC()->checkout()->set_data_from_cart($order);
        $order->set_status('pending');
        $order->save();
        $order->add_order_note(__('Created by the DoWaba chatbot after the customer approved the summary. Waiting for payment.', 'dowaba-ai-chatbot-for-woocommerce'));

        return $order;
    }

    /**
     * Cleans the customer data. If the country has provinces (for example Turkey) and the city name is a
     * province, the province is filled in, because shipping zones often use it.
     *
     * @return array<string, string>
     */
    public static function normalize_customer(array $input): array {
        $customer = [];
        foreach (['name', 'phone', 'address', 'city', 'state', 'postcode', 'country'] as $field) {
            $customer[$field] = isset($input[$field]) && is_scalar($input[$field]) ? sanitize_text_field((string) $input[$field]) : '';
        }
        $customer['email'] = isset($input['email']) && is_scalar($input['email']) ? sanitize_email((string) $input['email']) : '';

        $names = preg_split('/\s+/', $customer['name'], -1, PREG_SPLIT_NO_EMPTY);
        $customer['last_name']  = count($names) > 1 ? (string) array_pop($names) : '';
        $customer['first_name'] = implode(' ', $names);

        $country = strtoupper($customer['country']);
        $customer['country'] = isset(WC()->countries->get_countries()[$country]) ? $country : WC()->countries->get_base_country();
        $customer['state']   = self::find_state($customer['country'], $customer['state'] ?: $customer['city']);

        return $customer;
    }

    /** "istanbul", "Istanbul / Kadıköy" or "TR34" => "TR34". An unknown text gives an empty string. */
    private static function find_state(string $country, string $text): string {
        $states = WC()->countries->get_states($country) ?: [];
        if (isset($states[strtoupper($text)])) {
            return strtoupper($text);
        }

        // "İ" and "ı" must become "i" before the comparison, so accents are removed first.
        $simple = static fn(string $value): string => strtolower(remove_accents(trim($value)));
        $parts  = array_map($simple, preg_split('#[/,\-]#', $text));
        foreach ($states as $code => $name) {
            if (in_array($simple(Catalog::text($name)), $parts, true)) {
                return (string) $code;
            }
        }
        return '';
    }

    private static function start_empty_cart(array $customer): void {
        require_once DOWABA_AI_PLUGIN_DIR . 'includes/class-dowaba-memory-session.php';

        // WooCommerce leaves the cart functions out of REST requests.
        include_once WC_ABSPATH . 'includes/wc-cart-functions.php';
        include_once WC_ABSPATH . 'includes/wc-notice-functions.php';
        self::detach_other_carts();

        WC()->session = new MemorySession();
        WC()->session->init();
        WC()->customer = new \WC_Customer(0, true);

        foreach (['billing', 'shipping'] as $type) {
            WC()->customer->{"set_{$type}_country"}($customer['country']);
            WC()->customer->{"set_{$type}_state"}($customer['state']);
            WC()->customer->{"set_{$type}_postcode"}($customer['postcode']);
            WC()->customer->{"set_{$type}_city"}($customer['city']);
            WC()->customer->{"set_{$type}_address"}($customer['address']);
        }
        WC()->customer->set_billing_email($customer['email']);
        WC()->customer->set_billing_phone($customer['phone']);

        // The cart must not write cookies or a saved cart: there is no browser behind this request.
        add_filter('woocommerce_cart_session_initialize', '__return_false', 999);
        WC()->cart = new \WC_Cart();
        remove_filter('woocommerce_cart_session_initialize', '__return_false', 999);
    }

    /**
     * If WooCommerce or another plugin has already created a cart, that cart listens to the same events.
     * It is empty, so it would clear the shipping method of our cart. Its listeners are removed.
     */
    private static function detach_other_carts(): void {
        global $wp_filter;

        foreach (['woocommerce_add_to_cart', 'woocommerce_after_calculate_totals', 'woocommerce_cart_emptied', 'shutdown'] as $event) {
            foreach (isset($wp_filter[$event]) ? $wp_filter[$event]->callbacks : [] as $priority => $listeners) {
                foreach ($listeners as $listener) {
                    $owner = is_array($listener['function']) ? $listener['function'][0] : null;
                    if ($owner instanceof \WC_Cart || $owner instanceof \WC_Cart_Session) {
                        remove_action($event, $listener['function'], $priority);
                    }
                }
            }
        }
    }

    /** @return array{status: int, body: array}|null */
    private static function shipping_problem(array $customer): ?array {
        $cart = WC()->cart;
        if (!$cart->needs_shipping()) {
            return null; // Digital products and services need no address.
        }

        $missing = array_values(array_filter(['address', 'city'], static fn($field) => $customer[$field] === ''));
        if ($missing) {
            return self::problem(400, ['error' => 'customer address required for delivery', 'missing' => $missing]);
        }
        if (!wc_shipping_enabled() || wc_get_shipping_method_count(true) === 0) {
            return null; // The shop has no shipping methods, so there is no shipping cost to add.
        }
        if (!$cart->show_shipping()) {
            return self::problem(400, ['error' => 'full address required to calculate shipping', 'missing' => ['state', 'postcode']]);
        }
        if (self::shipping_label() === null) {
            return self::problem(409, ['error' => 'the shop has no delivery method for this address']);
        }
        return null;
    }

    private static function shipping_label(): ?string {
        $labels = [];
        $chosen = (array) WC()->session->get('chosen_shipping_methods', []);
        foreach (WC()->shipping()->get_packages() as $key => $package) {
            $rate = $package['rates'][$chosen[$key] ?? ''] ?? null;
            if ($rate) {
                $labels[] = Catalog::text($rate->get_label());
            }
        }
        return $labels ? implode(', ', $labels) : null;
    }

    private static function cart_error(): string {
        $errors = array_map(static fn($notice) => Catalog::text($notice['notice']), wc_get_notices('error'));
        wc_clear_notices();
        return implode(' ', $errors);
    }

    private static function problem(int $status, array $body): array {
        return ['status' => $status, 'body' => $body];
    }

    private static function money(float $amount): float {
        return round($amount, wc_get_price_decimals());
    }
}
