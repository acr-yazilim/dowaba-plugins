<?php
/**
 * DoWaba AI for PrestaShop - Order and customer reader
 *
 * Who may see an order? Two ways only:
 *   1. The person knows the order reference AND the e-mail of the order. PrestaShop uses the same
 *      rule on its guest tracking page. The order number is not enough here: numbers count up, so
 *      anybody who knows the e-mail could try them one after the other.
 *   2. The person writes from WhatsApp with the phone number of the order. WhatsApp proves the
 *      number; DoWaba passes it on, the AI cannot change it.
 * A phone number or an e-mail that is only typed in the chat proves nothing and opens nothing.
 *
 * Who is a customer? Only the WhatsApp number of an address in the customer's own name counts. A gift
 * goes to another person, and that person must not see the account of the buyer.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaOrderReader
{
    public const MAX_ORDERS = 5;
    public const CART_MAX_AGE_DAYS = 30;

    /** More addresses than this with the same last digits: the search is given up and nobody is chosen. */
    public const MAX_CANDIDATES = 200;

    /** @var Context */
    private $context;

    /** @var int */
    private $idLang;

    public function __construct(Context $context)
    {
        $this->context = $context;
        $this->idLang = (int) $context->language->id;
    }

    // ---------------------------------------------------------------- order status

    /**
     * @throws DowabaApiException 404 with the same message for "no such order" and "not your order"
     */
    public function find(string $reference, string $email, string $verifiedPhone): Order
    {
        $reference = strtoupper(ltrim(trim($reference), '#'));
        foreach ($this->ordersWithReference($reference) as $order) {
            // Some shops replace the 9 letters by running numbers. Everybody can count, so they need the phone too.
            if ((!ctype_digit($reference) && $this->hasEmail($order, $email)) || $this->hasPhone($order, $verifiedPhone)) {
                return $order;
            }
        }
        // The order number opens an order only together with the proven phone number, see above.
        $order = ctype_digit($reference) ? new Order((int) $reference) : null;
        if ($order && $this->isOfThisShop($order) && $this->hasPhone($order, $verifiedPhone)) {
            return $order;
        }

        throw new DowabaApiException(404, 'order_not_found', 'No order matches. Ask the customer to check the order reference (9 letters, in the confirmation e-mail) and the e-mail used for the order. An order number is not enough.');
    }

    /**
     * @return Order[] One checkout can create several orders with the same reference
     */
    private function ordersWithReference(string $reference): array
    {
        if ('' === $reference) {
            return [];
        }
        $rows = Db::getInstance()->executeS(
            'SELECT id_order FROM `' . _DB_PREFIX_ . "orders` WHERE reference = '" . pSQL($reference) . "' ORDER BY id_order DESC LIMIT 5"
        );
        $orders = [];
        foreach ($rows ?: [] as $row) {
            $orders[] = new Order((int) $row['id_order']);
        }

        return array_values(array_filter($orders, [$this, 'isOfThisShop']));
    }

    /** False for an order that does not exist and for an order of another shop of the same PrestaShop. */
    private function isOfThisShop(Order $order): bool
    {
        return $order->id && (int) $order->id_shop === (int) $this->context->shop->id;
    }

    private function hasEmail(Order $order, string $email): bool
    {
        $customer = new Customer((int) $order->id_customer);

        return '' !== $email && Tools::strtolower($customer->email) === Tools::strtolower($email);
    }

    private function hasPhone(Order $order, string $verifiedPhone): bool
    {
        return '' !== $verifiedPhone
            && ($this->addressHasPhone((int) $order->id_address_delivery, $verifiedPhone)
                || $this->addressHasPhone((int) $order->id_address_invoice, $verifiedPhone));
    }

    private function addressHasPhone(int $idAddress, string $verifiedPhone): bool
    {
        $address = new Address($idAddress);
        $country = new Country((int) $address->id_country);
        foreach ([$address->phone, $address->phone_mobile] as $phone) {
            if ($phone && DowabaPhone::matches($verifiedPhone, (string) $phone, (int) $country->call_prefix)) {
                return true;
            }
        }

        return false;
    }

    public function summary(Order $order): array
    {
        $state = new OrderState((int) $order->current_state, $this->idLang);
        $currency = new Currency((int) $order->id_currency);

        return [
            'order_id' => (int) $order->id,
            'reference' => $order->reference,
            'status' => $state->name,
            'paid' => (bool) $state->paid,
            'shipped' => (bool) $state->shipped,
            'total' => (float) $order->total_paid_tax_incl,
            'currency' => $currency->iso_code,
            'created_at' => $order->date_add,
        ];
    }

    public function detail(Order $order): array
    {
        $items = [];
        foreach ($order->getProductsDetail() as $row) {
            $items[] = ['name' => $row['product_name'], 'quantity' => (int) $row['product_quantity']];
        }

        return array_merge($this->summary($order), [
            'updated_at' => $order->date_upd,
            'items' => $items,
            'shipments' => $this->shipments($order),
            'order_url' => $this->trackingPage($order),
        ]);
    }

    private function shipments(Order $order): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT oc.tracking_number, c.name, c.url
             FROM `' . _DB_PREFIX_ . 'order_carrier` oc
             LEFT JOIN `' . _DB_PREFIX_ . 'carrier` c ON c.id_carrier = oc.id_carrier
             WHERE oc.id_order = ' . (int) $order->id
        );
        $shipments = [];
        foreach ($rows ?: [] as $row) {
            $number = (string) $row['tracking_number'];
            // PrestaShop writes the shop name as "0" for the shop's own carrier.
            $carrier = '0' === (string) $row['name'] ? Configuration::get('PS_SHOP_NAME') : $row['name'];
            $shipments[] = [
                'carrier' => $carrier,
                'tracking_number' => '' !== $number ? $number : null,
                'tracking_url' => '' !== $number && $row['url'] ? str_replace('@', rawurlencode($number), $row['url']) : null,
            ];
        }

        return $shipments;
    }

    /** Guests open the order with reference + e-mail; registered customers sign in. */
    public function trackingPage(Order $order): string
    {
        $customer = new Customer((int) $order->id_customer);
        if ($customer->is_guest) {
            return $this->context->link->getPageLink('guest-tracking', true, null, ['order_reference' => $order->reference]);
        }

        return $this->context->link->getPageLink('history', true);
    }

    // ---------------------------------------------------------------- the person in the chat

    /**
     * Accounts and guest records of the person with this WhatsApp number. An address in another name
     * (gift, office, neighbour) is no proof, because its phone number belongs to somebody else.
     *
     * @return int[] Newest first
     */
    public function customerIds(string $verifiedPhone): array
    {
        $digits = DowabaPhone::digits($verifiedPhone);
        if (Tools::strlen($digits) < DowabaPhone::MIN_DIGITS) {
            return [];
        }
        // The database narrows the list by the last digits, DowabaPhone then compares exactly. Any separator can
        // stand between the digits. In a short number the last digits must not reach into the country code (3 digits
        // at most): the second account with the number would not be found.
        $ending = str_split(substr($digits, -min(7, strlen($digits) - 3)));
        $ending = "'" . implode('[^0-9]*', $ending) . "[^0-9]*$'";
        $rows = Db::getInstance()->executeS(
            'SELECT a.id_customer, a.phone, a.phone_mobile, co.call_prefix,
                    a.firstname, a.lastname, cu.firstname AS owner_firstname, cu.lastname AS owner_lastname
             FROM `' . _DB_PREFIX_ . 'address` a
             INNER JOIN `' . _DB_PREFIX_ . 'customer` cu ON cu.id_customer = a.id_customer AND cu.active = 1 AND cu.deleted = 0
             LEFT JOIN `' . _DB_PREFIX_ . 'country` co ON co.id_country = a.id_country
             WHERE a.deleted = 0 AND cu.id_shop = ' . (int) $this->context->shop->id . '
             AND (a.phone REGEXP ' . $ending . ' OR a.phone_mobile REGEXP ' . $ending . ')
             ORDER BY a.id_customer DESC LIMIT ' . (self::MAX_CANDIDATES + 1)
        ) ?: [];
        if (count($rows) > self::MAX_CANDIDATES) {
            return [];
        }

        $ids = [];
        foreach ($rows as $row) {
            if (!self::isSameName($row['firstname'] . $row['lastname'], $row['owner_firstname'] . $row['owner_lastname'])) {
                continue;
            }
            foreach ([$row['phone'], $row['phone_mobile']] as $phone) {
                if ($phone && DowabaPhone::matches($verifiedPhone, $phone, (int) $row['call_prefix'])) {
                    $ids[(int) $row['id_customer']] = (int) $row['id_customer'];
                }
            }
        }

        return array_values($ids);
    }

    /**
     * Capital letters and spaces do not matter. Turkish has four letters i (I, ı, İ, i), they count as one.
     * A name without a letter ("-", ".") is a placeholder and proves nothing.
     */
    public static function isSameName(string $a, string $b): bool
    {
        $simple = function (string $name): string {
            return mb_strtolower(str_replace(['I', 'ı', 'İ'], 'i', (string) preg_replace('/\s+/u', '', $name)), 'UTF-8');
        };

        return 1 === preg_match('/\p{L}/u', $a) && $simple($a) === $simple($b);
    }

    /**
     * The registered account of the person, when exactly one account has the number.
     */
    public function accountId(string $verifiedPhone): int
    {
        $accounts = [];
        foreach ($this->customerIds($verifiedPhone) as $id) {
            $customer = new Customer($id);
            if (!$customer->is_guest) {
                $accounts[] = $id;
            }
        }

        return 1 === count($accounts) ? $accounts[0] : 0;
    }

    /**
     * @param int[] $customerIds
     */
    public function profile(array $customerIds): array
    {
        $customer = new Customer($customerIds[0]);
        $rows = Db::getInstance()->executeS(
            'SELECT id_order FROM `' . _DB_PREFIX_ . 'orders`
             WHERE id_customer IN (' . implode(',', array_map('intval', $customerIds)) . ')
             AND id_shop = ' . (int) $this->context->shop->id . '
             ORDER BY id_order DESC LIMIT ' . self::MAX_ORDERS
        );
        $orders = [];
        foreach ($rows ?: [] as $row) {
            $orders[] = $this->summary(new Order((int) $row['id_order']));
        }

        return [
            'first_name' => $customer->firstname,
            'customer_since' => $customer->date_add,
            'recent_orders' => $orders,
        ];
    }

    /**
     * What these customers left in the cart in the last 30 days.
     *
     * @param int[] $customerIds
     *
     * @return array|null null = no open cart
     */
    public function openCart(array $customerIds, DowabaProductReader $products): ?array
    {
        // A cart without lines is not worth a reminder, so the lines are joined here.
        $idCart = (int) Db::getInstance()->getValue(
            'SELECT c.id_cart FROM `' . _DB_PREFIX_ . 'cart` c
             INNER JOIN `' . _DB_PREFIX_ . 'cart_product` cp ON cp.id_cart = c.id_cart
             LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON o.id_cart = c.id_cart
             WHERE c.id_customer IN (' . implode(',', array_map('intval', $customerIds)) . ')
             AND c.id_shop = ' . (int) $this->context->shop->id . '
             AND o.id_order IS NULL
             AND c.date_upd > DATE_SUB(NOW(), INTERVAL ' . self::CART_MAX_AGE_DAYS . ' DAY)
             ORDER BY c.date_upd DESC'
        );
        if (!$idCart) {
            return null;
        }

        $lines = Db::getInstance()->executeS(
            'SELECT id_product, id_product_attribute, quantity FROM `' . _DB_PREFIX_ . 'cart_product` WHERE id_cart = ' . $idCart
        );
        $items = [];
        foreach ($lines ?: [] as $line) {
            try {
                $product = $products->load((int) $line['id_product']);
            } catch (DowabaApiException $e) {
                continue; // no longer sold
            }
            $idVariant = (int) $line['id_product_attribute'];
            $items[] = array_merge(
                $products->summary($product),
                $products->price($product, $idVariant),
                $products->stock($product, $idVariant),
                ['variant_id' => $idVariant ?: null, 'quantity' => (int) $line['quantity']]
            );
        }

        return $items ? [
            'items' => $items,
            'cart_url' => $this->context->link->getPageLink('cart', true, null, ['action' => 'show']),
        ] : null;
    }
}
