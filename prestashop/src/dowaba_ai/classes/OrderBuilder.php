<?php
/**
 * DoWaba AI for PrestaShop - Order builder
 *
 * Turns a chat order into a normal PrestaShop order.
 *
 * All amounts come from a real PrestaShop cart: taxes of the delivery country, carrier price,
 * discounts and minimum order amount are the ones of the shop. Nothing is calculated here.
 *
 *   summary()  builds a temporary cart, reads the totals and deletes the cart again
 *   place()    checks the products again, builds the cart again, checks that the total did not change
 *              and creates the order
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaOrderBuilder
{
    public const MAX_ITEMS = 50;
    public const MAX_QUANTITY = 999;

    /**
     * Payment methods that need no card page. The value is the order state of the shop, first match wins.
     */
    public const PAYMENT_MODULES = [
        'ps_cashondelivery' => ['PS_OS_COD_VALIDATION', 'PS_OS_PREPARATION'],
        'ps_wirepayment' => ['PS_OS_BANKWIRE'],
        'ps_checkpayment' => ['PS_OS_CHEQUE'],
    ];

    /** @var Context */
    private $context;

    /** @var DowabaProductReader */
    private $products;

    public function __construct(Context $context, DowabaProductReader $products)
    {
        $this->context = $context;
        $this->products = $products;
    }

    // ---------------------------------------------------------------- request

    /**
     * Checks products, variants and stock.
     *
     * @param array $items Rows with product_id, variant_id (optional), quantity
     *
     * @return array[] Clean rows
     */
    public function readItems(array $items): array
    {
        if (!$items) {
            throw new DowabaApiException(400, 'items_required', 'Send at least one product.');
        }
        if (count($items) > self::MAX_ITEMS) {
            throw new DowabaApiException(400, 'too_many_items', 'At most ' . self::MAX_ITEMS . ' different products.');
        }

        $clean = [];
        foreach ($items as $item) {
            $item = is_array($item) ? $item : [];
            $product = $this->products->load((int) ($item['product_id'] ?? 0));
            $quantity = min(self::MAX_QUANTITY, max(1, (int) ($item['quantity'] ?? 1)));
            $idVariant = $this->chooseVariant($product, (int) ($item['variant_id'] ?? 0));

            if (Product::getRequiredCustomizableFieldsStatic((int) $product->id)) {
                throw new DowabaApiException(409, 'order_on_product_page', 'This product needs a personalisation. Send the product link so the customer can order on the page.', ['url' => $this->context->link->getProductLink($product)]);
            }
            $stock = $this->products->stock($product, $idVariant);
            if (!$stock['can_order']) {
                throw new DowabaApiException(409, 'not_available', 'This product cannot be ordered now. Offer another product or variant.', ['product_id' => (int) $product->id, 'name' => $product->name, 'stock' => $stock['stock']]);
            }
            if ($stock['in_stock'] && $stock['stock'] < $quantity && !$this->allowsBackOrder($product)) {
                throw new DowabaApiException(409, 'insufficient_stock', 'Offer the available quantity.', ['product_id' => (int) $product->id, 'name' => $product->name, 'requested' => $quantity, 'available' => $stock['stock']]);
            }

            $clean[] = ['product_id' => (int) $product->id, 'variant_id' => $idVariant, 'quantity' => $quantity];
        }

        return $clean;
    }

    private function allowsBackOrder(Product $product): bool
    {
        return (bool) Product::isAvailableWhenOutOfStock(StockAvailable::outOfStock((int) $product->id));
    }

    /**
     * @return int Variant id, 0 for a product without variants
     */
    private function chooseVariant(Product $product, int $idVariant): int
    {
        $variants = $product->hasAttributes() ? $this->products->variants($product) : [];
        if (!$variants) {
            return 0;
        }
        $ids = array_column($variants, 'variant_id');
        if (in_array($idVariant, $ids, true)) {
            return $idVariant;
        }
        if (1 === count($ids)) {
            return $ids[0];
        }

        throw new DowabaApiException(409, 'variant_required', 'Ask the customer which variant they want. Read the variants with psm_product_detail and send variant_id.', ['product_id' => (int) $product->id, 'name' => $product->name, 'examples' => array_slice(array_column($variants, 'label'), 0, 3)]);
    }

    /**
     * Checks name and address and tells the assistant which answers are missing.
     *
     * @param array $customer Fields sent by the assistant
     * @param string $verifiedPhone WhatsApp number of the person, or empty
     *
     * @return array Clean fields, ready for makeAddress()
     */
    public function readCustomer(array $customer, string $verifiedPhone): array
    {
        $text = function (string $key) use ($customer): string {
            $value = $customer[$key] ?? '';

            return is_scalar($value) ? trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $value))) : '';
        };

        $country = $this->findCountry($text('country'));
        $clean = [
            'name' => $this->cleanName($text('name')),
            'phone' => $text('phone') ?: ('' !== $verifiedPhone ? '+' . DowabaPhone::digits($verifiedPhone) : ''),
            'email' => Tools::strtolower($text('email')),
            'address' => $text('address'),
            'address2' => $text('address2'),
            'postcode' => Tools::strtoupper($text('postcode')),
            'city' => $text('city'),
            'id_country' => (int) $country->id,
            'id_state' => 0,
            'identity_number' => $text('identity_number'),
        ];

        $missing = [];
        foreach (['name', 'phone', 'address', 'city'] as $field) {
            if ('' === $clean[$field]) {
                $missing[] = $field;
            }
        }
        if ($country->need_zip_code && '' === $clean['postcode']) {
            $missing[] = 'postcode';
        }
        if ($country->contains_states) {
            $clean['id_state'] = $this->findState($text('state'), (int) $country->id);
            if (!$clean['id_state']) {
                $missing[] = 'state';
            }
        }
        if (Country::isNeedDniByCountryId((int) $country->id) && '' === $clean['identity_number']) {
            $missing[] = 'identity_number';
        }
        if ('' === $clean['email'] && !Configuration::get('PS_GUEST_CHECKOUT_ENABLED')) {
            $missing[] = 'email';
        }
        if ($missing) {
            throw new DowabaApiException(422, 'missing_customer_fields', 'Ask the customer for these fields, then call psm_order_preview again.', ['missing' => $missing, 'country' => $country->iso_code]);
        }

        if ('' !== $clean['email'] && !Validate::isEmail($clean['email'])) {
            throw new DowabaApiException(422, 'invalid_customer_field', 'The e-mail address is not valid. Ask again.', ['field' => 'email']);
        }
        if ('' !== $clean['postcode'] && $country->zip_code_format && !$country->checkZipCode($clean['postcode'])) {
            throw new DowabaApiException(422, 'invalid_customer_field', 'The postcode does not fit the country. Ask again.', ['field' => 'postcode', 'format' => str_replace(['N', 'L', 'C'], ['0', 'A', $country->iso_code], $country->zip_code_format)]);
        }
        $error = $this->makeAddress($clean)->validateFields(false, true);
        if (true !== $error) {
            throw new DowabaApiException(422, 'invalid_customer_field', 'Ask the customer to correct the address.', ['detail' => strip_tags((string) $error)]);
        }

        return $clean;
    }

    /** PrestaShop refuses digits and symbols in names. */
    private function cleanName(string $name): string
    {
        $name = (string) preg_replace('/[^\p{L}\p{M}\s\'’-]+/u', ' ', $name);

        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /**
     * @param string $value ISO code or name; empty = country of the shop
     */
    private function findCountry(string $value): Country
    {
        $id = (int) Configuration::get('PS_COUNTRY_DEFAULT');
        if ('' !== $value) {
            $value = 'UK' === Tools::strtoupper($value) ? 'GB' : $value;
            $id = preg_match('/^[a-z]{2}$/i', $value)
                ? (int) Country::getByIso($value)
                : (int) Country::getIdByName(null, $value);
        }
        $country = new Country($id, (int) $this->context->language->id);
        if (!Validate::isLoadedObject($country) || !$country->active) {
            throw new DowabaApiException(422, 'country_not_served', 'The shop does not deliver to this country. Send country as a 2-letter code, e.g. FR.', ['country' => $value]);
        }

        return $country;
    }

    private function findState(string $value, int $idCountry): int
    {
        if ('' === $value) {
            return 0;
        }

        return (int) Db::getInstance()->getValue(
            'SELECT id_state FROM `' . _DB_PREFIX_ . 'state`
             WHERE id_country = ' . $idCountry . " AND active = 1
             AND (name = '" . pSQL($value) . "' OR iso_code = '" . pSQL($value) . "')"
        );
    }

    // ---------------------------------------------------------------- summary

    /**
     * Totals and payment methods for the customer. Leaves nothing behind in the shop.
     *
     * @param array $request items + customer from readItems() and readCustomer()
     * @param int $idAccount Registered account of the person, or 0
     */
    public function summary(array $request, int $idAccount): array
    {
        $customer = $idAccount ? new Customer($idAccount) : new Customer();
        $address = null;
        $cart = null;
        try {
            $address = $this->saveAddress($request['customer'], $idAccount);
            $cart = $this->saveCart($request['items'], $customer, $address);
            $payments = $this->paymentMethods($cart, $customer);
            if (!$payments) {
                throw new DowabaApiException(409, 'order_on_website', 'This shop has no payment method for chat orders (cash on delivery, bank transfer or check). Send the product links so the customer can order and pay on the website.');
            }

            return array_merge($this->totals($cart), ['payment_methods' => $payments]);
        } finally {
            if ($cart) {
                $cart->delete();
            }
            if ($address) {
                $address->delete();
            }
        }
    }

    private function totals(Cart $cart): array
    {
        $lines = [];
        foreach ($cart->getProducts() as $row) {
            $lines[] = array_filter([
                'name' => $row['name'],
                'variant' => $row['attributes_small'] ?? '',
                'quantity' => (int) $row['cart_quantity'],
                'unit_price' => Tools::ps_round((float) $row['price_wt'], 2),
                'line_total' => Tools::ps_round((float) $row['total_wt'], 2),
            ], function ($value) {
                return '' !== $value && null !== $value;
            });
        }
        $discount = (float) $cart->getOrderTotal(true, Cart::ONLY_DISCOUNTS);

        return array_filter([
            'items' => $lines,
            'products_total' => (float) $cart->getOrderTotal(true, Cart::ONLY_PRODUCTS),
            'discount' => $discount > 0 ? $discount : null,
            'shipping' => (float) $cart->getOrderTotal(true, Cart::ONLY_SHIPPING),
            'carrier' => $this->carrierName($cart),
            'total' => (float) $cart->getOrderTotal(true, Cart::BOTH),
            'currency' => $this->context->currency->iso_code,
        ], function ($value) {
            return null !== $value;
        });
    }

    private function carrierName(Cart $cart): ?string
    {
        if ($cart->isVirtualCart()) {
            return null;
        }
        $carrier = new Carrier((int) $cart->id_carrier, (int) $this->context->language->id);

        return Validate::isLoadedObject($carrier) ? $carrier->name : null;
    }

    // ---------------------------------------------------------------- order

    /**
     * Creates the order.
     *
     * @param string $paymentModule Module name chosen by the customer; empty = first available
     *
     * @throws DowabaApiException "total_changed" when the price is no longer the confirmed one
     */
    public function place(array $request, int $idAccount, float $confirmedTotal, string $paymentModule): Order
    {
        // Between the summary and the yes, the shop owner may have hidden a product, sold the last one or
        // switched the shop to catalogue mode.
        if ($this->readItems($request['items']) !== $request['items']) {
            throw new DowabaApiException(409, 'product_changed', 'A product changed since the summary. Make a new summary with psm_order_preview and ask the customer again.');
        }

        $customer = $idAccount ? new Customer($idAccount) : $this->createCustomer($request['customer']);
        $address = null;
        $cart = null;
        $idOrder = 0;
        try {
            $address = $this->saveAddress($request['customer'], (int) $customer->id);
            $cart = $this->saveCart($request['items'], $customer, $address);
            $total = (float) $cart->getOrderTotal(true, Cart::BOTH);
            if (abs($total - $confirmedTotal) >= 0.01) {
                throw new DowabaApiException(409, 'total_changed', '', ['totals' => $this->totals($cart)]);
            }

            $name = $this->pickPayment($this->paymentMethods($cart, $customer), $paymentModule);
            $idOrder = $this->validate($cart, $customer, $name, $total);
        } finally {
            if (!$idOrder) {
                // No order: remove what was created for it. An existing account is never touched.
                if ($cart) {
                    $cart->delete();
                }
                if ($address) {
                    $address->delete();
                }
                if (!$idAccount) {
                    $customer->delete();
                }
            }
        }

        return new Order($idOrder);
    }

    private function pickPayment(array $available, string $wanted): string
    {
        $names = array_column($available, 'id');
        if (!$names) {
            throw new DowabaApiException(409, 'order_on_website', 'No payment method for chat orders is available any more. Send the product links.');
        }
        if ('' === $wanted) {
            return $names[0];
        }
        if (!in_array($wanted, $names, true)) {
            throw new DowabaApiException(422, 'unknown_payment_method', 'Use one of the listed ids. Make a new preview first.', ['payment_methods' => $names]);
        }

        return $wanted;
    }

    private function validate(Cart $cart, Customer $customer, string $moduleName, float $total): int
    {
        $module = Module::getInstanceByName($moduleName);
        $idState = 0;
        foreach (self::PAYMENT_MODULES[$moduleName] as $key) {
            $idState = $idState ?: (int) Configuration::get($key);
        }

        try {
            // validateOrder() is defined in PaymentModule, the parent of every payment module.
            call_user_func(
                [$module, 'validateOrder'],
                (int) $cart->id,
                $idState,
                $total,
                $module->displayName,
                'Order taken in chat by DoWaba AI. The customer confirmed the summary.',
                $this->mailVariables($moduleName),
                (int) $cart->id_currency,
                false,
                $customer->secure_key
            );
        } catch (Throwable $e) {
            // Other modules run inside validateOrder() (mail, ERP...). Their error can come after the
            // order is saved, so the database decides, not the exception.
            DowabaAuditLogger::shopError('order', $e, (int) $cart->id);
        }

        $idOrder = (int) Db::getInstance()->getValue(
            'SELECT id_order FROM `' . _DB_PREFIX_ . 'orders` WHERE id_cart = ' . (int) $cart->id . ' ORDER BY id_order ASC',
            false
        );
        if (!$idOrder) {
            throw new RuntimeException('PrestaShop did not create the order');
        }

        return $idOrder;
    }

    /** The order e-mails of the bank transfer and check modules contain these fields. */
    private function mailVariables(string $moduleName): array
    {
        $values = [
            '{bankwire_owner}' => 'BANK_WIRE_OWNER',
            '{bankwire_details}' => 'BANK_WIRE_DETAILS',
            '{bankwire_address}' => 'BANK_WIRE_ADDRESS',
            '{check_name}' => 'CHEQUE_NAME',
            '{check_address}' => 'CHEQUE_ADDRESS',
        ];
        $variables = [];
        foreach ($values as $variable => $key) {
            $variables[$variable] = nl2br((string) Configuration::get($key));
        }
        $variables['{check_address_html}'] = $variables['{check_address}'];

        return 'ps_cashondelivery' === $moduleName ? [] : $variables;
    }

    /** What the customer must know to pay, for the chat answer. */
    public function paymentInstructions(string $moduleName): array
    {
        if ('ps_wirepayment' === $moduleName) {
            return array_filter([
                'account_owner' => (string) Configuration::get('BANK_WIRE_OWNER'),
                'bank_details' => (string) Configuration::get('BANK_WIRE_DETAILS'),
                'bank_address' => (string) Configuration::get('BANK_WIRE_ADDRESS'),
            ]);
        }
        if ('ps_checkpayment' === $moduleName) {
            return array_filter([
                'payable_to' => (string) Configuration::get('CHEQUE_NAME'),
                'send_to' => (string) Configuration::get('CHEQUE_ADDRESS'),
            ]);
        }

        return [];
    }

    // ---------------------------------------------------------------- PrestaShop objects

    /**
     * Payment modules that are active and allowed for this country, customer group, carrier and currency.
     *
     * @return array[] Rows with id and label
     */
    private function paymentMethods(Cart $cart, Customer $customer): array
    {
        $idShop = (int) $this->context->shop->id;
        $address = new Address((int) $cart->id_address_invoice);
        $groups = $customer->id ? $customer->getGroups() : [(int) Configuration::get('PS_GUEST_GROUP')];

        $methods = [];
        foreach (array_keys(self::PAYMENT_MODULES) as $name) {
            if ('ps_cashondelivery' === $name && $cart->isVirtualCart()) {
                continue; // nothing is delivered
            }
            $module = Module::isInstalled($name) && Module::isEnabled($name) ? Module::getInstanceByName($name) : null;
            if (!$module || !$module->active) {
                continue;
            }
            $where = ' WHERE id_module = ' . (int) $module->id . ' AND id_shop = ' . $idShop;
            $allowed = $this->exists('module_country', $where . ' AND id_country = ' . (int) $address->id_country)
                && (!Group::isFeatureActive() || $this->exists('module_group', $where . ' AND id_group IN (' . implode(',', array_map('intval', $groups)) . ')'))
                && ($cart->isVirtualCart() || $this->exists('module_carrier', $where . ' AND id_reference = ' . (int) (new Carrier((int) $cart->id_carrier))->id_reference))
                && $this->acceptsCurrency((int) $module->id, (int) $cart->id_currency);
            if ($allowed) {
                $methods[] = ['id' => $name, 'label' => $module->displayName];
            }
        }

        return $methods;
    }

    private function exists(string $table, string $where): bool
    {
        return (bool) Db::getInstance()->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . $table . '`' . $where);
    }

    private function acceptsCurrency(int $idModule, int $idCurrency): bool
    {
        $rows = Db::getInstance()->executeS(
            'SELECT id_currency FROM `' . _DB_PREFIX_ . 'module_currency` WHERE id_module = ' . $idModule . ' AND id_shop = ' . (int) $this->context->shop->id
        );
        // Modules without a currency setting have no rows. -1 and -2 mean "customer" and "default" currency.
        foreach ($rows ?: [['id_currency' => $idCurrency]] as $row) {
            if ((int) $row['id_currency'] < 0 || (int) $row['id_currency'] === $idCurrency) {
                return true;
            }
        }

        return false;
    }

    /**
     * A new guest customer. A chat order is never attached to an existing account because of a typed
     * e-mail address: anybody can type the e-mail of somebody else.
     */
    private function createCustomer(array $data): Customer
    {
        $guest = (bool) Configuration::get('PS_GUEST_CHECKOUT_ENABLED');
        if (!$guest && Customer::customerExists($data['email'])) {
            throw new DowabaApiException(409, 'account_exists', 'An account with this e-mail exists. Ask the customer to sign in and order on the website, or to give another e-mail.');
        }

        list($first, $last) = $this->splitName($data['name']);
        $customer = new Customer();
        $customer->firstname = $first;
        $customer->lastname = $last;
        // ".invalid" is reserved: PrestaShop needs an e-mail, and no mail can reach a stranger.
        $customer->email = $data['email'] ?: 'chat-' . bin2hex(random_bytes(6)) . '@no-email.invalid';
        $customer->passwd = Tools::hash(bin2hex(random_bytes(16)));
        $customer->is_guest = $guest;
        $customer->newsletter = false;
        $customer->optin = false;
        $customer->active = true;
        $customer->id_default_group = (int) Configuration::get($guest ? 'PS_GUEST_GROUP' : 'PS_CUSTOMER_GROUP');
        $customer->id_lang = (int) $this->context->language->id;
        if (!$customer->add()) {
            throw new RuntimeException('Customer could not be created');
        }

        return $customer;
    }

    private function splitName(string $name): array
    {
        $words = explode(' ', $name);
        $last = count($words) > 1 ? array_pop($words) : '-';

        return [mb_substr(implode(' ', $words), 0, 32, 'UTF-8'), mb_substr($last, 0, 32, 'UTF-8')];
    }

    private function makeAddress(array $data): Address
    {
        list($first, $last) = $this->splitName($data['name']);
        $address = new Address();
        $address->alias = 'DoWaba AI';
        $address->firstname = $first;
        $address->lastname = $last;
        $address->address1 = mb_substr($data['address'], 0, 128, 'UTF-8');
        $address->address2 = mb_substr($data['address2'], 0, 128, 'UTF-8');
        $address->postcode = $data['postcode'];
        $address->city = mb_substr($data['city'], 0, 64, 'UTF-8');
        $address->id_country = $data['id_country'];
        $address->id_state = $data['id_state'];
        $address->phone = $data['phone'];
        $address->dni = $data['identity_number'];

        return $address;
    }

    private function saveAddress(array $data, int $idCustomer): Address
    {
        $address = $this->makeAddress($data);
        $address->id_customer = $idCustomer;
        if (!$address->add()) {
            throw new RuntimeException('Address could not be saved');
        }

        return $address;
    }

    /**
     * Saves a cart with products and carrier. From here on PrestaShop calculates with this cart.
     */
    private function saveCart(array $items, Customer $customer, Address $address): Cart
    {
        $cart = new Cart();
        $cart->id_shop = (int) $this->context->shop->id;
        $cart->id_shop_group = (int) $this->context->shop->id_shop_group;
        $cart->id_customer = (int) $customer->id;
        $cart->id_address_delivery = (int) $address->id;
        $cart->id_address_invoice = (int) $address->id;
        $cart->id_currency = (int) $this->context->currency->id;
        $cart->id_lang = (int) $this->context->language->id;
        $cart->secure_key = $customer->secure_key ?: md5(bin2hex(random_bytes(16)));
        if (!$cart->add()) {
            throw new RuntimeException('Cart could not be saved');
        }

        $this->context->cart = $cart;
        $this->context->customer = $customer;
        $this->context->country = new Country((int) $address->id_country, (int) $this->context->language->id);
        $cart->setTaxCalculationMethod();

        try {
            foreach ($items as $item) {
                $this->addToCart($cart, $item);
            }
            $this->chooseCarrier($cart);
            $this->checkMinimumAmount($cart);
        } catch (Throwable $e) {
            $cart->delete();
            throw $e;
        }

        return $cart;
    }

    private function addToCart(Cart $cart, array $item): void
    {
        $result = $cart->updateQty($item['quantity'], $item['product_id'], $item['variant_id'] ?: null, false, 'up', (int) $cart->id_address_delivery);
        if (true === $result || 1 === $result) {
            return;
        }
        if (-1 === $result) {
            $minimum = $item['variant_id']
                ? (int) (new Combination($item['variant_id']))->minimal_quantity
                : (int) (new Product($item['product_id']))->minimal_quantity;
            throw new DowabaApiException(409, 'minimum_quantity', 'Tell the customer the minimum quantity.', ['product_id' => $item['product_id'], 'minimum' => $minimum]);
        }

        throw new DowabaApiException(409, 'not_available', 'The shop refused this product or quantity. Check the stock again.', ['product_id' => $item['product_id']]);
    }

    private function chooseCarrier(Cart $cart): void
    {
        $options = $cart->getDeliveryOptionList(null, true);
        if (!$options && !$cart->isVirtualCart()) {
            throw new DowabaApiException(422, 'no_delivery', 'No carrier of the shop delivers this order to this address.');
        }
        $cart->setDeliveryOption($cart->getDeliveryOption(null, false, false));
        $cart->update();
    }

    private function checkMinimumAmount(Cart $cart): void
    {
        $minimum = (float) Configuration::get('PS_PURCHASE_MINIMUM');
        if ($minimum > 0 && (float) $cart->getOrderTotal(false, Cart::ONLY_PRODUCTS) < $minimum) {
            throw new DowabaApiException(422, 'minimum_amount', 'The order is below the minimum amount of the shop (products, tax excluded).', ['minimum' => $minimum, 'currency' => $this->context->currency->iso_code]);
        }
    }
}
