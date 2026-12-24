<?php
/**
 * DoWaba AI for PrestaShop - API for the assistant
 *
 * DoWaba calls this address when the assistant needs shop data or takes an order:
 *   /index.php?fc=module&module=dowaba_ai&controller=api&action=products&q=shirt
 *
 * This file only checks the request, calls the right class and writes JSON. The work is done in:
 *   DowabaProductReader  products, variants, stock, categories
 *   DowabaOrderReader    order status, customer and open cart
 *   DowabaOrderBuilder   order summary and order creation
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'dowaba_ai/dowaba_ai.php';

class Dowaba_AiApiModuleFrontController extends ModuleFrontController
{
    /** action in the URL => [method, scope, name in the log] */
    public const ACTIONS = [
        'products' => ['products', 'read', 'psm_product_search'],
        'product' => ['product', 'read', 'psm_product_detail'],
        'compare' => ['compare', 'read', 'psm_product_compare'],
        'stock' => ['stock', 'read', 'psm_stock_check'],
        'categories' => ['categories', 'read', 'psm_category_list'],
        'order' => ['order', 'read', 'psm_order_status'],
        'customer_lookup' => ['customerLookup', 'read', 'psm_customer_lookup'],
        'cart_recover' => ['cartRecover', 'read', 'psm_cart_recover'],
        'order_preview' => ['orderPreview', 'write', 'psm_order_preview'],
        'order_confirm' => ['orderConfirm', 'write', 'psm_order_confirm'],
    ];

    public $auth = false;

    /** Shops with SSL answer on https. "false" would redirect https requests to http. */
    public $ssl = true;

    /** @var float */
    private $startTime = 0.0;

    /** @var string Stays "refused" until the key is checked and the action is known */
    private $logName = DowabaAuditLogger::REFUSED;

    /** @var DowabaProductReader */
    private $products;

    /** @var DowabaOrderReader */
    private $orders;

    public function initContent()
    {
        $this->startTime = microtime(true);
        ob_start(); // a PHP notice of another module must not break the JSON

        try {
            DowabaAuth::check();
            $action = Tools::getValue('action', '');
            if (!is_string($action) || !isset(self::ACTIONS[$action])) {
                throw new DowabaApiException(400, 'unknown_action', '', ['valid_actions' => array_keys(self::ACTIONS)]);
            }
            list($method, $scope, $this->logName) = self::ACTIONS[$action];
            DowabaScopeGuard::check($scope);
            $this->useShopDefaults();
            $this->respond(200, $this->$method());
        } catch (DowabaApiException $e) {
            $this->respond($e->getCode(), $e->getPayload());
        } catch (Throwable $e) {
            DowabaAuditLogger::shopError($this->logName, $e);
            $this->respond(500, ['error' => 'shop_error', 'note' => 'The shop could not answer. Apologise and offer the website or a colleague. Do not guess.']);
        }
    }

    /** Answers do not depend on cookies or browser settings: default language and currency, no customer. */
    private function useShopDefaults(): void
    {
        $this->context->language = new Language((int) Configuration::get('PS_LANG_DEFAULT'));
        $this->context->currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));
        $this->context->customer = new Customer();
        $this->products = new DowabaProductReader($this->context);
        $this->orders = new DowabaOrderReader($this->context);
    }

    // ================================================================ catalog

    private function products(): array
    {
        $query = $this->param('q');
        $idCategory = max(0, (int) $this->param('category_id'));
        if ('' === $query && !$idCategory) {
            throw new DowabaApiException(400, 'query_required', 'Send q (search words) or category_id.');
        }
        $limit = (int) $this->param('limit') ?: 10;
        $rows = $this->products->search($query, $idCategory, max(1, min(50, $limit)));

        $result = ['data' => $rows, 'count' => count($rows), 'shop_language' => $this->context->language->iso_code];
        if (!$rows) {
            $result['note'] = 'Nothing found. Try one shorter word in the shop language, or read psm_category_list.';
        }

        return $result;
    }

    private function product(): array
    {
        $product = $this->products->load((int) $this->param('id'));

        return ['data' => $this->products->detail($product)];
    }

    private function compare(): array
    {
        $ids = Tools::getValue('ids', '');
        $ids = is_array($ids) ? $ids : explode(',', (string) $ids);
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (count($ids) < 2 || count($ids) > 3) {
            throw new DowabaApiException(400, 'two_or_three_products', 'Send 2 or 3 different product ids.');
        }

        $products = [];
        $values = [];
        foreach ($ids as $id) {
            $product = $this->products->load($id);
            $features = $this->products->features($product);
            $products[] = array_merge($this->products->summary($product), ['attributes' => $features]);
            foreach ($features as $name => $value) {
                $values[$name][$id] = $value;
            }
        }

        $common = [];
        $different = [];
        foreach ($values as $name => $byProduct) {
            if (count($byProduct) === count($ids) && 1 === count(array_unique($byProduct))) {
                $common[$name] = reset($byProduct);
            } else {
                $different[$name] = $byProduct;
            }
        }

        return ['data' => ['products' => $products, 'common_attributes' => $common, 'unique_differences' => $different]];
    }

    private function stock(): array
    {
        $id = (int) $this->param('product_id');
        $sku = $this->param('sku');
        if (!$id && '' !== $sku) {
            $found = $this->products->idsByReference($sku);
            $id = $found ? $found[0] : 0;
        }
        $product = $this->products->load($id);
        $summary = $this->products->summary($product);
        unset($summary['cover']);

        return ['data' => array_merge($summary, ['variants' => $this->products->variants($product)])];
    }

    private function categories(): array
    {
        $rows = $this->products->categories(max(0, (int) $this->param('parent_id')));

        return ['data' => $rows, 'count' => count($rows)];
    }

    // ================================================================ orders and customers

    private function order(): array
    {
        $reference = $this->param('reference') ?: $this->param('id');
        if ('' === $reference) {
            throw new DowabaApiException(400, 'reference_required', 'Ask for the order reference and the e-mail of the order.');
        }
        $order = $this->orders->find($reference, $this->param('email'), $this->verifiedPhone());

        return ['data' => $this->orders->detail($order)];
    }

    private function customerLookup(): array
    {
        return ['data' => $this->orders->profile($this->personInChat())];
    }

    private function cartRecover(): array
    {
        $cart = $this->orders->openCart($this->personInChat(), $this->products);

        return $cart ? ['data' => $cart] : ['data' => null, 'note' => 'This customer has no open cart.'];
    }

    /**
     * Customer records of the person who writes now.
     *
     * @return int[]
     */
    private function personInChat(): array
    {
        $phone = $this->verifiedPhone();
        if ('' === $phone) {
            throw new DowabaApiException(403, 'identity_not_verified', 'Personal data is available only on WhatsApp, where the phone number is proven. For an order, ask for order reference and e-mail and use psm_order_status.');
        }
        $ids = $this->orders->customerIds($phone);
        if (!$ids) {
            throw new DowabaApiException(404, 'customer_not_found', 'No customer has this WhatsApp number. Continue as with a new customer.');
        }

        return $ids;
    }

    /**
     * WhatsApp number of the person in the chat, or empty.
     * DoWaba fills these fields from the signed WhatsApp message. The AI cannot write them. On other
     * channels a number is only typed text (or a caller id, which can be faked), so it is ignored.
     */
    private function verifiedPhone(): string
    {
        $identity = $this->body()['identity'] ?? [
            'channel' => $this->param('identity_channel'),
            'phone' => $this->param('identity_phone'),
        ];
        if (!is_array($identity) || 'whatsapp' !== ($identity['channel'] ?? '')) {
            return '';
        }

        $phone = $identity['phone'] ?? '';

        return is_scalar($phone) ? DowabaPhone::digits((string) $phone) : '';
    }

    // ================================================================ order in chat

    private function orderPreview(): array
    {
        $body = $this->body();
        $builder = new DowabaOrderBuilder($this->context, $this->products);
        $phone = $this->verifiedPhone();
        $request = [
            'items' => $builder->readItems(is_array($body['items'] ?? null) ? $body['items'] : []),
            'customer' => $builder->readCustomer(is_array($body['customer'] ?? null) ? $body['customer'] : [], $phone),
            'account' => $this->orders->accountId($phone),
        ];
        $summary = $builder->summary($request, $request['account']);
        $request['total'] = $summary['total'];

        $terms = $this->termsUrl();
        if ($terms) {
            $summary['terms_url'] = $terms;
        }

        return [
            'preview_id' => DowabaOrderPreview::store($request),
            'expires_in_seconds' => DowabaOrderPreview::TTL_SECONDS,
            'summary' => $summary,
            'note' => 'Show products, shipping, total, delivery address and payment methods. If terms_url is set, share it. Call psm_order_confirm only after a clear yes.',
        ];
    }

    private function orderConfirm(): array
    {
        $body = $this->body();
        $id = is_string($body['preview_id'] ?? null) ? trim($body['preview_id']) : '';
        if (!DowabaOrderPreview::isValidId($id)) {
            throw new DowabaApiException(400, 'invalid_preview_id', 'Use the preview_id of psm_order_preview.');
        }
        if (!filter_var($body['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw new DowabaApiException(400, 'not_confirmed', 'The customer must say yes to the summary first.');
        }

        $builder = new DowabaOrderBuilder($this->context, $this->products);
        $request = DowabaOrderPreview::claim($id);
        if (null === $request) {
            return $this->alreadyHandled($id, $builder);
        }

        // Mail servers can be slow. The order must be finished even when DoWaba stops waiting.
        ignore_user_abort(true);
        @set_time_limit(120);
        try {
            $payment = is_string($body['payment_method'] ?? null) ? $body['payment_method'] : '';
            $order = $builder->place($request, (int) $request['account'], (float) $request['total'], $payment);
        } catch (DowabaApiException $e) {
            DowabaOrderPreview::discard($id);
            if ('total_changed' !== $e->getMessage()) {
                throw $e;
            }
            $totals = $e->getPayload()['totals'];
            $request['total'] = $totals['total'];
            throw new DowabaApiException(409, 'total_changed', 'No order yet. Tell the customer the new total and ask again. Then confirm with this new preview_id.', ['preview_id' => DowabaOrderPreview::store($request), 'new_total' => $totals['total'], 'shipping' => $totals['shipping'], 'currency' => $totals['currency']]);
        } catch (Throwable $e) {
            DowabaOrderPreview::discard($id);
            throw $e;
        }
        DowabaOrderPreview::finish($id, (int) $order->id);

        return $this->orderCreated($order, $builder, false);
    }

    /** The same confirmation came again, e.g. DoWaba did not get the first answer in time. */
    private function alreadyHandled(string $id, DowabaOrderBuilder $builder): array
    {
        $row = DowabaOrderPreview::row($id);
        if ($row && 'done' === $row['state']) {
            return $this->orderCreated(new Order((int) $row['id_order']), $builder, true);
        }
        if ($row && 'processing' === $row['state'] && $row['late']) {
            // The server stopped in the middle. The order may exist, a new summary could create it twice.
            throw new DowabaApiException(409, 'order_unclear', 'It is not known whether the order was created. Do not make a new preview. Tell the customer that the shop checks the order and answers.');
        }
        if ($row && 'processing' === $row['state']) {
            throw new DowabaApiException(409, 'order_in_progress', 'The order is being created. Call psm_order_confirm again with the same preview_id in a few seconds. Do not make a new preview.');
        }

        throw new DowabaApiException(410, 'preview_expired', 'Make a new summary with psm_order_preview and ask the customer again.');
    }

    private function orderCreated(Order $order, DowabaOrderBuilder $builder, bool $repeated): array
    {
        $data = array_merge($this->orders->summary($order), [
            'payment_method' => $order->payment,
            'payment_instructions' => $builder->paymentInstructions((string) $order->module),
            'order_url' => $this->orders->trackingPage($order),
        ]);
        if ($repeated) {
            $data['already_created'] = true;
        }

        return [
            'data' => $data,
            'note' => 'Tell the customer the order reference and how to pay. order_url is the order page, not a card payment link.',
        ];
    }

    /** Page with the terms of sale, when the shop asks customers to accept them. */
    private function termsUrl(): ?string
    {
        $idPage = (int) Configuration::get('PS_CONDITIONS_CMS_ID');

        return Configuration::get('PS_CONDITIONS') && $idPage ? $this->context->link->getCMSLink($idPage) : null;
    }

    // ================================================================ request and response

    /**
     * Value from the JSON body or from the address. Functions with personal data send a body, all others
     * use the address. Shops that connected with an older version still send everything in the address.
     */
    private function param(string $name): string
    {
        $value = $this->body()[$name] ?? Tools::getValue($name, '');

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function body(): array
    {
        static $body = null;
        if (null === $body) {
            $json = json_decode((string) file_get_contents('php://input'), true);
            $body = is_array($json) ? $json : [];
        }

        return $body;
    }

    private function respond(int $status, array $payload): void
    {
        $duration = (int) round((microtime(true) - $this->startTime) * 1000);
        $error = $status >= 400 ? (string) $payload['error'] : null;
        if (DowabaAuth::SWITCHED_OFF !== $error) {
            DowabaAuditLogger::write($this->logName, DowabaAuth::clientIp(), $status, $duration, $error);
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        ini_set('serialize_precision', '-1'); // 23.33 and not 23.329999999999998
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Dowaba-Duration: ' . $duration);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
    }
}
