<?php
/**
 * Dowaba AI Connector — turns a chat order into a normal Magento order.
 *
 * All amounts come from a real Magento cart: taxes, shipping price, discounts and minimum amount are the ones
 * of the shop. Nothing is calculated here.
 *
 *   summary() builds a temporary cart, reads the totals and deletes the cart again
 *   place()   builds the cart again, checks that the total did not change and creates the order
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Model;

use Dowaba\AiConnector\Model\Api\ApiException;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Model\StockStateException;
use Magento\Checkout\Helper\Data as Checkout;
use Magento\Customer\Api\Data\GroupInterface;
use Magento\Directory\Helper\Data as Directory;
use Magento\Directory\Model\AllowedCountries;
use Magento\Directory\Model\RegionFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Framework\Validator\Exception as OrderRuleException;
use Magento\Payment\Model\Checks\ZeroTotal;
use Magento\Payment\Model\MethodInterface;
use Magento\Payment\Model\MethodList;
use Magento\Quote\Model\CustomerManagement;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\QuoteManagement;
use Magento\Quote\Model\QuoteValidator;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class OrderBuilder
{
    public const UNCLEAR_NOTE = 'It is not known whether the order was created. Do not make a new summary. Tell the customer that the shop checks the order and answers.';

    private const MAX_ITEMS = 50;
    private const MAX_QUANTITY = 999;

    /**
     * Payment methods of Magento that need no card page. The first one that the shop accepts is the default.
     * Magento offers "free" only for a total of 0, and then nothing else.
     */
    private const PAYMENT_METHODS = ['cashondelivery', 'banktransfer', 'checkmo', 'free'];

    /** Only these exceptions have a text that is written for customers. Others can name files or tables. */
    private const CUSTOMER_MESSAGES = [LocalizedException::class, StockStateException::class, OrderRuleException::class];

    /** Field of a Magento address => field that the assistant sends. */
    private const FIELDS = [
        'firstname' => 'name', 'lastname' => 'name', 'street' => 'address', 'telephone' => 'phone',
        'region' => 'state', 'regionId' => 'state', 'countryId' => 'country',
    ];

    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ProductStock $productStock,
        private readonly StoreManagerInterface $storeManager,
        private readonly Directory $directory,
        private readonly Checkout $checkout,
        private readonly AllowedCountries $allowedCountries,
        private readonly RegionFactory $regionFactory,
        private readonly QuoteFactory $quoteFactory,
        private readonly QuoteValidator $quoteValidator,
        private readonly QuoteManagement $quoteManagement,
        private readonly CustomerManagement $customerManagement,
        private readonly MethodList $methodList,
        private readonly ZeroTotal $zeroTotal,
        private readonly OrderCollectionFactory $orderCollectionFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    // ---------------------------------------------------------------- request

    /**
     * @param mixed $items Rows with product_id and quantity
     * @return array<int,int> product ID => quantity. Two rows of one product become one.
     */
    public function readItems(mixed $items): array
    {
        $clean = [];
        foreach (is_array($items) ? $items : [] as $item) {
            $id = is_array($item) && is_scalar($item['product_id'] ?? null) ? (int) $item['product_id'] : 0;
            if ($id <= 0) {
                throw new ApiException(400, 'product_id_required', 'Send the product_id of every product.');
            }
            $quantity = is_scalar($item['quantity'] ?? null) ? (int) $item['quantity'] : 1;
            $clean[$id] = min(self::MAX_QUANTITY, ($clean[$id] ?? 0) + max(1, $quantity));
        }
        if (!$clean || count($clean) > self::MAX_ITEMS) {
            throw new ApiException(400, 'items_required', 'Send 1 to ' . self::MAX_ITEMS . ' different products.');
        }

        return $clean;
    }

    /** Clean texts, as long as the columns of Magento. Which fields are required is decided by the shop, see checkAddress(). */
    public function readCustomer(mixed $customer): array
    {
        $clean = [];
        foreach (['name', 'phone', 'email', 'address', 'city', 'postcode', 'state', 'country'] as $field) {
            $value = is_array($customer) && is_scalar($customer[$field] ?? null) ? (string) $customer[$field] : '';
            // Old Magento versions run {{...}} in a name as a command when they write the e-mail of the order.
            $clean[$field] = mb_substr(trim((string) preg_replace('/[\s\p{Cc}{}]+/u', ' ', strip_tags($value))), 0, $field === 'postcode' ? 20 : 255);
        }
        $clean['email'] = strtolower($clean['email']);
        if ($clean['email'] !== '' && !filter_var($clean['email'], FILTER_VALIDATE_EMAIL)) {
            throw new ApiException(422, 'invalid_customer_field', 'The e-mail address is not valid. Ask again.', ['field' => 'email']);
        }

        $store = $this->storeManager->getStore();
        $country = strtoupper($clean['country']) ?: $this->directory->getDefaultCountry($store);
        $clean['country'] = $country === 'UK' ? 'GB' : $country;
        if (!in_array($clean['country'], $this->allowedCountries->getAllowedCountries(ScopeInterface::SCOPE_STORE, $store->getId()), true)) {
            throw new ApiException(
                422,
                'country_not_served',
                'The shop does not deliver to this country. Send country as a 2-letter code, for example DE.',
                ['country' => $clean['country']]
            );
        }

        return $clean;
    }

    // ---------------------------------------------------------------- summary and order

    /**
     * Totals and payment methods for the customer. Leaves nothing behind in the shop.
     *
     * @param array $request items and customer from readItems() and readCustomer()
     */
    public function summary(array $request): array
    {
        $quote = $this->quoteFactory->create();
        try {
            $this->fill($quote, $request);

            return $this->totals($quote);
        } finally {
            $this->remove($quote);
        }
    }

    /**
     * Creates the order.
     *
     * @param array $request As for summary(), with the shipping_method and the total that the customer confirmed
     *                       and the payment_method that the customer chose (its code; without it the first one)
     */
    public function place(array $request): Order
    {
        $quote = $this->quoteFactory->create();
        try {
            $this->fill($quote, $request);
            $totals = $this->totals($quote);
            // A discount or fee of the chosen method can make the total too small or too large for this method.
            if (!isset($totals['payment_methods'][$totals['payment_method']])) {
                throw new ApiException(422, 'payment_method_refused', 'The shop does not accept this payment method for this total. Make a new summary with mgm_order_preview and offer one of the listed payment methods.', ['payment_methods' => array_keys($totals['payment_methods'])]);
            }
            if ($totals['currency'] !== $request['currency'] || $totals['shipping_method'] !== $request['shipping_method']
                || abs($totals['total'] - $request['total']) > 0.005) {
                throw new ApiException(409, 'total_changed', '', ['totals' => $totals]);
            }
        } catch (\Throwable $e) {
            $this->remove($quote);
            throw $e;
        }

        return $this->submit($quote);
    }

    private function submit(Quote $quote): Order
    {
        try {
            $order = $this->quoteManagement->submit($quote);
        } catch (\Throwable $e) {
            // Other modules run inside submit() (mail, ERP...). Their error can come after the order is saved,
            // so the database decides, not the exception.
            $this->logger->error('Dowaba order create failed: ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
            try {
                $order = $this->orderCollectionFactory->create()->addFieldToFilter('quote_id', $quote->getId())->getFirstItem();
            } catch (\Throwable $unknown) {
                throw new ApiException(409, 'order_unclear', self::UNCLEAR_NOTE); // the cart stays, for the owner of the shop
            }
            if (!$order->getId()) {
                $this->remove($quote);
                throw $e instanceof LocalizedException ? $this->refused($e) : $e;
            }
        }

        return $order;
    }

    /** What the customer must know to pay. */
    public function paymentInstructions(Order $order): string
    {
        $method = $order->getPayment()->getMethodInstance();

        return trim(strip_tags($method->getCode() === 'checkmo'
            ? $method->getPayableTo() . "\n" . $method->getMailingAddress()
            : (string) $method->getConfigData('instructions')));
    }

    // ---------------------------------------------------------------- Magento cart

    /** Products, address, shipping and payment. From here on Magento calculates with this cart. */
    private function fill(Quote $quote, array $request): void
    {
        $customer = $request['customer'];
        $quote->setStore($this->storeManager->getStore());
        $quote->setCustomerIsGuest(true)->setCustomerGroupId(GroupInterface::NOT_LOGGED_IN_ID);
        $quote->setCustomerEmail($customer['email'] ?: MissingEmail::create());

        foreach ($request['items'] as $productId => $quantity) {
            $this->addProduct($quote, (int) $productId, $quantity);
        }
        // Chat orders are guest orders. Magento checks this only in its own checkout. Some products need an account too, like downloads.
        if (!$this->checkout->isAllowedGuestCheckout($quote)) {
            throw new ApiException(409, 'order_on_website', 'Only customers with an account can order this in the shop. Send the product links, so that the customer can sign in and order on the website.');
        }
        $address = $this->addressData($customer) + ['email' => $quote->getCustomerEmail()];
        $quote->setCustomerFirstname($address['firstname'])->setCustomerLastname($address['lastname']);
        $this->checkAddress($quote->getBillingAddress()->addData($address));

        $quote->getShippingAddress()->addData($address);
        $shipping = $request['shipping_method'] ?? '';
        $this->calculate($quote, $shipping);

        $payment = $request['payment_method'] ?? '';
        $methods = $this->payments($quote);
        if (!$methods) {
            throw new ApiException(409, 'order_on_website', 'This shop has no payment method for chat orders (cash on delivery, bank transfer or check). Send the product links, so that the customer can order and pay on the website.');
        }
        if ($payment !== '' && !isset($methods[$payment])) {
            throw new ApiException(422, 'unknown_payment_method', 'Use one of the listed codes. Make a new summary with mgm_order_preview first.', ['payment_methods' => array_keys($methods)]);
        }
        try {
            // Discounts, fees and free shipping can depend on the payment method, so Magento calculates again. Like in
            // the checkout of Magento, the address gets the method too: other modules read it there.
            $quote->getPayment()->importData(['method' => $payment ?: array_key_first($methods)]);
            ($quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress())
                ->setPaymentMethod($quote->getPayment()->getMethod());
            $this->calculate($quote, $shipping);
            $this->quoteValidator->validateBeforeSubmit($quote); // minimum amount and the other rules of the shop
            $this->customerManagement->validateAddresses($quote); // Magento 2.4.8 refuses some characters in a name or city
        } catch (LocalizedException $e) {
            throw $this->refused($e);
        }
    }

    private function calculate(Quote $quote, string $shippingMethod): void
    {
        if (!$quote->isVirtual()) {
            $address = $quote->getShippingAddress()->setCollectShippingRates(true);
            $quote->setTotalsCollectedFlag(false)->collectTotals()->save();
            $address->setShippingMethod($this->chooseShipping($address, $shippingMethod));
        }
        $quote->setTotalsCollectedFlag(false)->collectTotals()->save();
    }

    private function addProduct(Quote $quote, int $productId, int $quantity): void
    {
        try {
            /** @var Product $product */
            $product = $this->productRepository->getById($productId, false, $quote->getStoreId());
        } catch (NoSuchEntityException $e) {
            $product = null;
        }
        if (!$product || !in_array((int) $quote->getStore()->getWebsiteId(), array_map('intval', $product->getWebsiteIds()), true)) {
            throw new ApiException(404, 'product_not_found', 'Search the product again.', ['product_id' => $productId]);
        }

        try {
            $result = $quote->addProduct($product, $quantity);
        } catch (LocalizedException $e) {
            throw new ApiException(409, 'not_available', 'Tell the customer and offer the available quantity or another product.', [
                'product_id' => $productId,
                'name'       => (string) $product->getName(),
                'requested'  => $quantity,
                'available'  => $this->productStock->read($productId)['stock'],
            ] + $this->customerMessage($e));
        }
        if (is_string($result)) { // size, colour or another choice is missing
            throw new ApiException(409, 'order_on_product_page', 'The customer must choose options for this product. Send the product link.', [
                'product_id' => $productId, 'name' => (string) $product->getName(), 'url' => (string) $product->getProductUrl(),
            ]);
        }
    }

    private function addressData(array $customer): array
    {
        [$first, $last] = $this->splitName($customer['name']);
        $region = $this->regionFactory->create();
        if ($customer['state'] !== '') {
            $region->loadByName($customer['state'], $customer['country']);
            if (!$region->getId()) {
                $region->loadByCode($customer['state'], $customer['country']);
            }
        }

        return [
            'firstname'  => $first,
            'lastname'   => $last,
            'street'     => $customer['address'],
            'city'       => $customer['city'],
            'region_id'  => $region->getId(),
            'region'     => $region->getName() ?: $customer['state'],
            'postcode'   => $customer['postcode'],
            'country_id' => $customer['country'],
            'telephone'  => $customer['phone'],
        ];
    }

    /** Magento knows which fields the shop and the country need. */
    private function checkAddress(Address $address): void
    {
        $errors = $address->validate();
        if (is_array($errors)) {
            $fields = array_map(static function ($error): string {
                $field = $error instanceof Phrase ? (string) ($error->getArguments()['fieldName'] ?? '') : '';

                return self::FIELDS[$field] ?? ($field ?: (string) $error);
            }, $errors);
            throw new ApiException(422, 'missing_customer_fields', 'Ask the customer for these fields, then call mgm_order_preview again.', [
                'missing' => array_values(array_unique($fields)), 'country' => $address->getCountryId(),
            ]);
        }
    }

    /** Magento needs a last name. */
    private function splitName(string $name): array
    {
        $words = $name === '' ? [] : explode(' ', $name);
        $last = count($words) > 1 ? array_pop($words) : ($words ? '-' : '');

        return [implode(' ', $words), $last];
    }

    /** The method of the summary if it still exists, otherwise the cheapest one. */
    private function chooseShipping(Address $address, string $wanted): string
    {
        $prices = [];
        foreach ($address->getAllShippingRates() as $rate) {
            // Store pickup needs a chosen branch.
            if (!$rate->getErrorMessage() && $rate->getCarrier() !== 'instore') {
                $prices[$rate->getCode()] = (float) $rate->getPrice();
            }
        }
        if (!$prices) {
            throw new ApiException(422, 'no_delivery', 'No shipping method of the shop delivers this order to this address.');
        }

        return isset($prices[$wanted]) ? $wanted : (string) array_search(min($prices), $prices, true);
    }

    /** @return array<string,MethodInterface> Methods that Magento allows for this cart, by code */
    private function payments(Quote $quote): array
    {
        $available = [];
        foreach ($this->methodList->getAvailableMethods($quote) as $method) {
            if ($this->zeroTotal->isApplicable($method, $quote)) {
                $available[$method->getCode()] = $method;
            }
        }

        $offline = [];
        foreach (self::PAYMENT_METHODS as $code) {
            if (isset($available[$code])) {
                $offline[$code] = $available[$code];
            }
        }

        return $offline;
    }

    private function totals(Quote $quote): array
    {
        $address = $quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress();
        $items = [];
        foreach ($quote->getAllVisibleItems() as $item) {
            $items[] = [
                'product_id' => (int) $item->getProductId(),
                'name'       => (string) $item->getName(),
                'quantity'   => (float) $item->getQty(),
                'unit_price' => round((float) $item->getPriceInclTax(), 2),
                'line_total' => round((float) $item->getRowTotalInclTax(), 2),
            ];
        }

        return [
            'items'             => $items,
            'discount'          => round(abs((float) $address->getDiscountAmount()), 2),
            'shipping'          => round((float) $address->getShippingInclTax(), 2),
            'shipping_name'     => (string) $address->getShippingDescription(),
            'shipping_method'   => (string) $address->getShippingMethod(),
            'tax_in_the_total'  => round((float) $address->getTaxAmount(), 2),
            'total'             => round((float) $quote->getGrandTotal(), 2),
            'currency'          => (string) $quote->getQuoteCurrencyCode(),
            'payment_method'    => (string) $quote->getPayment()->getMethod(),
            'payment_methods'   => array_map(static fn(MethodInterface $method): string => (string) $method->getTitle(), $this->payments($quote)),
        ];
    }

    private function refused(LocalizedException $e): ApiException
    {
        return new ApiException(422, 'order_refused', 'The shop does not accept this order. Tell the customer the reason. No order was created.', $this->customerMessage($e));
    }

    private function customerMessage(LocalizedException $e): array
    {
        return in_array(get_class($e), self::CUSTOMER_MESSAGES, true) ? ['detail' => $e->getMessage()] : [];
    }

    private function remove(Quote $quote): void
    {
        if ($quote->getId()) {
            $quote->delete();
        }
    }
}
