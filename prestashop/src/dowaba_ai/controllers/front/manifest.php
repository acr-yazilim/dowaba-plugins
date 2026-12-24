<?php
/**
 * DoWaba AI for PrestaShop - Manifest
 *
 * DoWaba reads this public address once, when the shop is connected. The manifest lists the 10
 * functions the assistant may call and how to call them. It contains no secret and no shop data.
 *   /index.php?fc=module&module=dowaba_ai&controller=manifest
 *
 * How the templates work:
 *   {{arg.x}}         value chosen by the AI
 *   {{user.phone}}    WhatsApp number of the person, filled in by DoWaba; the AI cannot change it
 * DoWaba drops empty values, so optional fields may stay in the templates.
 *
 * Catalogue questions use GET. Functions with personal data use POST, because web servers and proxies
 * write addresses into their log files, but not the body.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'dowaba_ai/dowaba_ai.php';

class Dowaba_AiManifestModuleFrontController extends ModuleFrontController
{
    /** Who writes now. Filled in by DoWaba, see above. */
    public const IDENTITY = ['channel' => '{{user.channel}}', 'phone' => '{{user.phone}}'];

    public $auth = false;

    /** Shops with SSL answer on https. "false" would redirect https requests to http. */
    public $ssl = true;

    public function initContent()
    {
        ob_start(); // a PHP notice of another module must not break the JSON

        try {
            $this->respond(200, $this->manifest());
        } catch (Throwable $e) {
            DowabaAuditLogger::shopError('manifest', $e);
            $this->respond(500, ['error' => 'shop_error', 'note' => 'The shop could not create the manifest. The shop owner finds the error in Advanced Parameters > Logs.']);
        }
    }

    private function manifest(): array
    {
        $base = DowabaStoreUrl::base();

        return [
            'schema_version' => '1.0',
            // DoWaba finds an existing connection by this name. Do not change the format.
            'name' => 'PrestaShop — ' . (Configuration::get('PS_SHOP_NAME') ?: 'PrestaShop Store'),
            'plugin_version' => $this->module->version,
            'platform' => 'prestashop',
            'connection' => [
                'type' => 'http_api',
                'base_url' => $base . '/index.php',
                'auth_type' => 'bearer',
                'allowed_hosts' => [(string) parse_url($base, PHP_URL_HOST)],
            ],
            'functions' => array_merge($this->catalogFunctions(), $this->customerFunctions(), $this->orderFunctions()),
        ];
    }

    private function respond(int $status, array $payload): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
    }

    private function catalogFunctions(): array
    {
        $language = (new Language((int) Configuration::get('PS_LANG_DEFAULT')))->name;

        return [
            $this->read('psm_product_search', 'Search products', 'Finds products by name, description, SKU or category. The catalogue language is ' . $language . ': translate the search words first. Returns price, stock, link and photo.', 'products', [
                'query' => $this->text('Search words in ' . $language),
                'category_id' => $this->number('Only this category and its sub-categories (see psm_category_list)'),
                'limit' => $this->number('How many products, 1 to 50. Default 10'),
            ], [], ['q' => '{{arg.query}}', 'category_id' => '{{arg.category_id}}', 'limit' => '{{arg.limit}}']),

            $this->read('psm_product_detail', 'Product details', 'Description, features, photos and all variants (size, colour...) with their own price and stock.', 'product', [
                'product_id' => $this->number('product_id from psm_product_search'),
            ], ['product_id'], ['id' => '{{arg.product_id}}']),

            $this->read('psm_product_compare', 'Compare products', 'Compares 2 or 3 products: price, stock, same and different features.', 'compare', [
                'product_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => '2 or 3 product ids'],
            ], ['product_ids'], ['ids' => '{{arg.product_ids}}']),

            $this->read('psm_stock_check', 'Check stock', 'Current stock of a product and of each variant. Send product_id or sku.', 'stock', [
                'product_id' => $this->number('product_id from psm_product_search'),
                'sku' => $this->text('SKU, reference or EAN'),
            ], [], ['product_id' => '{{arg.product_id}}', 'sku' => '{{arg.sku}}']),

            $this->read('psm_category_list', 'List categories', 'Main categories of the shop, or the sub-categories of one category.', 'categories', [
                'parent_id' => $this->number('category_id of the parent. Leave empty for the main categories'),
            ], [], ['parent_id' => '{{arg.parent_id}}']),
        ];
    }

    private function customerFunctions(): array
    {
        return [
            $this->readPrivate('psm_order_status', 'Order status', 'Status, items and parcel tracking of one order. Ask for the order reference and the e-mail of the order. On WhatsApp, when the customer writes from the phone number of the order, the reference or the order number is enough.', 'order', [
                'reference' => $this->text('Order reference: 9 letters, e.g. XKBKNABJK, in the confirmation e-mail. An order number works only on WhatsApp, from the phone number of the order'),
                'email' => $this->text('E-mail used for the order'),
            ], ['reference'], ['reference' => '{{arg.reference}}', 'email' => '{{arg.email}}', 'identity' => self::IDENTITY]),

            $this->readPrivate('psm_customer_lookup', 'Recognise the customer', 'First name and last orders of the person who writes now. Works only on WhatsApp, with the proven phone number of the sender. Never ask for or send a phone number.', 'customer_lookup', [
                'reason' => $this->text('Why you need it, a few words'),
            ], [], ['identity' => self::IDENTITY]),

            $this->readPrivate('psm_cart_recover', 'Open cart', 'Products the person who writes now left in the cart on the website in the last 30 days. Works only on WhatsApp. Offer help to finish the order.', 'cart_recover', [
                'reason' => $this->text('Why you need it, a few words'),
            ], [], ['identity' => self::IDENTITY]),
        ];
    }

    private function orderFunctions(): array
    {
        $item = [
            'type' => 'object',
            'properties' => [
                'product_id' => $this->number('product_id from psm_product_search'),
                'variant_id' => $this->number('variant_id from psm_product_detail. Needed when the product has variants'),
                'quantity' => $this->number('Quantity, default 1'),
            ],
            'required' => ['product_id', 'quantity'],
        ];
        $customer = [
            'type' => 'object',
            'properties' => [
                'name' => $this->text('First and last name'),
                'phone' => $this->text('Phone number. On WhatsApp leave empty to use the number of the sender'),
                'email' => $this->text('E-mail for the order confirmation'),
                'address' => $this->text('Street and house number'),
                'address2' => $this->text('Flat, floor, building (optional)'),
                'postcode' => $this->text('Postcode'),
                'city' => $this->text('City'),
                'state' => $this->text('State or province, when the country uses one'),
                'country' => $this->text('2-letter country code, e.g. FR. Leave empty for the country of the shop'),
                'identity_number' => $this->text('Tax or identity number (DNI/NIF), only when the shop asks for it'),
            ],
            'required' => ['name', 'address', 'city'],
        ];

        return [
            $this->write('psm_order_preview', 'Prepare an order', 'Calculates the real total with taxes and shipping. Creates NO order. If fields are missing, the answer names them: ask the customer and call again. Show the summary and ask for a clear yes.', 'order_preview', [
                'items' => ['type' => 'array', 'items' => $item, 'description' => 'Products to order'],
                'customer' => $customer,
            ], ['items', 'customer'], [
                'items' => '{{arg.items}}',
                'customer' => '{{arg.customer}}',
                'identity' => self::IDENTITY,
            ], 20000),

            $this->write('psm_order_confirm', 'Create the order', 'Creates the order in the shop. Call it ONLY after the customer said yes to the summary of psm_order_preview. If the call fails without an answer, call it again with the same preview_id: it never creates a second order.', 'order_confirm', [
                'preview_id' => $this->text('preview_id from psm_order_preview'),
                'payment_method' => $this->text('id of the payment method the customer chose from the summary'),
                'confirmed' => ['type' => 'boolean', 'description' => 'true only after the customer said yes'],
            ], ['preview_id', 'confirmed'], [
                'preview_id' => '{{arg.preview_id}}',
                'payment_method' => '{{arg.payment_method}}',
                'confirmed' => '{{arg.confirmed}}',
            ], 30000),
        ];
    }

    // ---------------------------------------------------------------- building blocks

    private function text(string $description): array
    {
        return ['type' => 'string', 'description' => $description];
    }

    private function number(string $description): array
    {
        return ['type' => 'integer', 'description' => $description];
    }

    private function read(string $slug, string $name, string $description, string $action, array $properties, array $required, array $query): array
    {
        return $this->definition($slug, $name, $description, 'read', $properties, $required, [
            'method' => 'GET',
            'url_template' => '{{connection.base_url}}',
            'query_template' => array_merge($this->route($action), $query),
            'timeout_ms' => 10000,
        ]);
    }

    private function readPrivate(string $slug, string $name, string $description, string $action, array $properties, array $required, array $body): array
    {
        return $this->definition($slug, $name, $description, 'read', $properties, $required, $this->post($action, $body, 10000));
    }

    private function write(string $slug, string $name, string $description, string $action, array $properties, array $required, array $body, int $timeout): array
    {
        return $this->definition($slug, $name, $description, 'write', $properties, $required, $this->post($action, $body, $timeout));
    }

    private function post(string $action, array $body, int $timeout): array
    {
        return [
            'method' => 'POST',
            'url_template' => '{{connection.base_url}}',
            'query_template' => $this->route($action),
            'body_template' => $body,
            'timeout_ms' => $timeout,
        ];
    }

    private function route(string $action): array
    {
        return ['fc' => 'module', 'module' => 'dowaba_ai', 'controller' => 'api', 'action' => $action];
    }

    private function definition(string $slug, string $name, string $description, string $scope, array $properties, array $required, array $http): array
    {
        $parameters = ['type' => 'object', 'properties' => $properties];
        if ($required) {
            $parameters['required'] = $required;
        }

        return [
            'slug' => $slug,
            'name' => $name,
            'description' => $description,
            'auto_activate' => true,
            'scope' => $scope,
            'parameters' => $parameters,
            'http_config' => $http,
        ];
    }
}
