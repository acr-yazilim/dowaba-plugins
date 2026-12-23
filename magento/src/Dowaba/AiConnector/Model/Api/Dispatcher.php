<?php
/**
 * Dowaba AI Connector — API function dispatcher.
 *
 * The 10 manifest functions implemented against Magento's service contracts.
 * Each method takes a flat params array (see Controller\Api\Index::ACTIONS) and
 * returns ['status' => int, 'body' => array] or throws an ApiException. HTTP/auth/audit concerns live in
 * Controller\Api\Index — this class is pure store logic.
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Model\Api;

use Dowaba\AiConnector\Model\CustomerIdentity;
use Dowaba\AiConnector\Model\OrderBuilder;
use Dowaba\AiConnector\Model\OrderPreview;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status as ProductStatus;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Store\Model\StoreManagerInterface;

class Dispatcher
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ProductCollectionFactory $productCollectionFactory,
        private readonly CategoryCollectionFactory $categoryCollectionFactory,
        private readonly StockRegistryInterface $stockRegistry,
        private readonly OrderCollectionFactory $orderCollectionFactory,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly CustomerIdentity $identity,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderBuilder $orderBuilder,
        private readonly OrderPreview $orderPreview
    ) {
    }

    // ============================================================ READ functions

    public function products(array $p): array
    {
        $query = $this->text($p, 'q');
        $limit = max(1, min(50, (int) ($p['limit'] ?? 10)));

        if ($query === '') {
            return ['status' => 400, 'body' => ['error' => 'q parameter required']];
        }

        $collection = $this->productCollectionFactory->create();
        $collection->addAttributeToSelect(['name', 'sku', 'price', 'special_price', 'image', 'status', 'visibility']);
        $collection->addAttributeToFilter('status', ProductStatus::STATUS_ENABLED);
        $collection->addAttributeToFilter([
            ['attribute' => 'name', 'like' => '%' . $query . '%'],
            ['attribute' => 'sku', 'like' => '%' . $query . '%'],
        ]);
        $collection->setPageSize($limit)->setCurPage(1);

        $data = [];
        foreach ($collection as $product) {
            $data[] = $this->shapeProduct($product);
        }

        return ['status' => 200, 'body' => ['data' => $data, 'count' => count($data), 'query' => $query]];
    }

    public function product(array $p): array
    {
        $productId = (int) ($p['id'] ?? 0);
        if ($productId <= 0) {
            return ['status' => 400, 'body' => ['error' => 'id parameter required']];
        }

        try {
            $product = $this->productRepository->getById($productId);
        } catch (\Throwable $e) {
            return ['status' => 404, 'body' => ['error' => 'product not found', 'product_id' => $productId]];
        }

        $description = (string) ($product->getCustomAttribute('description')
            ? $product->getCustomAttribute('description')->getValue() : '');
        $cleanDescription = trim((string) preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($description, ENT_QUOTES, 'UTF-8'))));

        $gallery = $this->shapeGallery($product);

        $body = array_merge($this->shapeProduct($product), [
            'description'   => $cleanDescription,
            'weight'        => $product->getWeight() !== null ? (float) $product->getWeight() : null,
            'attributes'    => $this->shapeAttributes($product),
            'gallery'       => $gallery,        // ek ürün görselleri (OpenCart paritesi)
            'gallery_count' => count($gallery),
        ]);

        return ['status' => 200, 'body' => ['data' => $body]];
    }

    public function compare(array $p): array
    {
        $idsRaw = $p['ids'] ?? '';
        $ids = is_array($idsRaw) ? $idsRaw : explode(',', (string) $idsRaw);
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($id) => $id > 0)));

        if (count($ids) < 2 || count($ids) > 3) {
            return ['status' => 400, 'body' => ['error' => 'ids must contain 2 or 3 unique product IDs', 'received' => $ids]];
        }

        $products = [];
        $allAttributes = [];
        foreach ($ids as $pid) {
            try {
                $product = $this->productRepository->getById($pid);
            } catch (\Throwable $e) {
                continue;
            }
            $attrs = $this->shapeAttributes($product);
            $products[] = array_merge($this->shapeProduct($product), ['attributes' => $attrs]);
            foreach ($attrs as $name => $val) {
                $allAttributes[$name][$pid] = $val;
            }
        }

        if (count($products) < 2) {
            return ['status' => 404, 'body' => ['error' => 'not enough valid products found', 'received_ids' => $ids]];
        }

        $common = [];
        $differences = [];
        foreach ($allAttributes as $name => $values) {
            if (count($values) === count($products) && count(array_unique($values)) === 1) {
                $common[$name] = reset($values);
            } else {
                $differences[$name] = $values;
            }
        }

        return ['status' => 200, 'body' => ['data' => [
            'products'           => $products,
            'common_attributes'  => $common,
            'unique_differences' => $differences,
            'price_range' => [
                'min' => min(array_column($products, 'price')),
                'max' => max(array_column($products, 'price')),
            ],
        ]]];
    }

    public function stock(array $p): array
    {
        $productId = (int) ($p['product_id'] ?? 0);
        $sku = $this->text($p, 'sku');

        if ($productId <= 0 && $sku === '') {
            return ['status' => 400, 'body' => ['error' => 'product_id or sku required']];
        }

        try {
            $product = $productId > 0
                ? $this->productRepository->getById($productId)
                : $this->productRepository->get($sku);
        } catch (\Throwable $e) {
            return ['status' => 404, 'body' => ['error' => 'product not found']];
        }

        $stock = $this->stockQty((int) $product->getId());
        return ['status' => 200, 'body' => ['data' => [
            'product_id' => (int) $product->getId(),
            'name'       => (string) $product->getName(),
            'sku'        => (string) $product->getSku(),
            'stock'      => $stock,
            'in_stock'   => $stock > 0,
            'eta_days'   => $stock > 0 ? 0 : null,
        ]]];
    }

    public function categories(array $p): array
    {
        $parentId = max(0, (int) ($p['parent_id'] ?? 0));

        $collection = $this->categoryCollectionFactory->create();
        $collection->addAttributeToSelect(['name', 'is_active']);
        $collection->addFieldToFilter('is_active', 1);
        if ($parentId > 0) {
            $collection->addFieldToFilter('parent_id', $parentId);
        } else {
            // root level = children of the store root category (level 2)
            $collection->addFieldToFilter('level', 2);
        }
        $collection->setOrder('position', 'ASC');

        $data = [];
        foreach ($collection as $category) {
            $data[] = [
                'category_id' => (int) $category->getId(),
                'name'        => (string) $category->getName(),
                'parent_id'   => (int) $category->getParentId(),
            ];
        }

        return ['status' => 200, 'body' => ['data' => $data, 'count' => count($data), 'parent_id' => $parentId]];
    }

    /** The order number alone is not enough: numbers are easy to guess. The e-mail address must match too. */
    public function order(array $p): array
    {
        $orderId = $this->text($p, 'id');
        $email = strtolower($this->text($p, 'email'));

        if ($orderId === '' || $email === '') {
            return ['status' => 400, 'body' => ['error' => 'id and email required in the request body']];
        }

        $order = $this->isRealEmail($email) ? $this->findOrder($orderId, $email) : null;
        if ($order === null) {
            // The same answer for "no such order" and "not your order".
            return ['status' => 404, 'body' => ['error' => 'order not found']];
        }

        $shipping = $order->getShippingAddress();
        return ['status' => 200, 'body' => ['data' => [
            'order_id'         => (string) $order->getIncrementId(),
            'status'           => (string) ($order->getStatusLabel() ?: $order->getStatus()),
            'total'            => (float) $order->getGrandTotal(),
            'currency'         => (string) $order->getOrderCurrencyCode(),
            'created_at'       => (string) $order->getCreatedAt(),
            'modified_at'      => (string) $order->getUpdatedAt(),
            'shipping_city'    => $shipping ? (string) $shipping->getCity() : '',
            'shipping_country' => $shipping ? (string) $shipping->getCountryId() : '',
        ]]];
    }

    /** Greets a returning customer: first name and last orders of the person who writes now. */
    public function customerLookup(array $p): array
    {
        $person = $this->personInChat($p);
        if (is_array($person)) {
            return $person;
        }

        $customer = $this->customerRepository->getById($person);

        return ['status' => 200, 'body' => ['data' => [
            'first_name'     => (string) $customer->getFirstname(),
            'customer_since' => (string) $customer->getCreatedAt(),
            'recent_orders'  => $this->recentOrdersForCustomer($person),
        ]]];
    }

    /** Tells the person who writes now what is still in the cart that Magento saved for the account. */
    public function cartRecover(array $p): array
    {
        $person = $this->personInChat($p);
        if (is_array($person)) {
            return $person;
        }

        try {
            $lines = $this->cartRepository->getActiveForCustomer($person)->getAllVisibleItems();
        } catch (NoSuchEntityException $e) {
            $lines = [];
        }
        if (!$lines) {
            return ['status' => 404, 'body' => [
                'error'   => 'no_saved_cart',
                'message' => 'This customer has no saved cart.',
            ]];
        }

        $items = [];
        foreach ($lines as $line) {
            $items[] = [
                'product_id' => (int) $line->getProductId(),
                'name'       => (string) $line->getName(),
                'quantity'   => (float) $line->getQty(),
            ];
        }

        return ['status' => 200, 'body' => ['data' => [
            'recover_link' => rtrim($this->storeManager->getStore()->getBaseUrl(), '/') . '/customer/account/login/',
            'items'        => $items,
            'note'         => 'The link opens the sign-in page. After signing in, the customer sees this cart.',
        ]]];
    }

    // ============================================================ WRITE functions

    public function orderPreview(array $p): array
    {
        $request = [
            'items'    => $this->orderBuilder->readItems($p['items'] ?? null),
            'customer' => $this->orderBuilder->readCustomer($p['customer'] ?? null),
        ];
        ignore_user_abort(true); // the temporary cart must be deleted even when DoWaba stops waiting
        $summary = $this->orderBuilder->summary($request);

        return ['status' => 200, 'body' => $this->savePreview($request, $summary) + [
            'summary' => $summary,
            'note'    => 'AI\'ya: ürünleri, kargoyu, toplamı, teslimat adresini ve ödeme yöntemlerini müşteriye göster, "Onaylıyor musun?" diye sor. Müşteri açıkça "Evet" derse mgm_order_confirm çağır.',
        ]];
    }

    public function orderConfirm(array $p): array
    {
        $id = $this->text($p, 'preview_id');
        if (!$this->orderPreview->isValidId($id)) {
            throw new ApiException(400, 'invalid_preview_id', 'Use the preview_id of mgm_order_preview.');
        }
        if (!filter_var($p['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw new ApiException(400, 'not_confirmed', 'The customer must say yes to the summary first.');
        }

        $request = $this->orderPreview->claim($id);
        if ($request === null) {
            return $this->alreadyConfirmed($id);
        }

        // Mail servers can be slow. The order must be finished even when DoWaba stops waiting.
        ignore_user_abort(true);
        $request['payment_method'] = $this->text($p, 'payment_method') ?: ($request['payment_method'] ?? '');
        try {
            $order = $this->orderBuilder->place($request);
        } catch (\Throwable $e) {
            if ($e instanceof ApiException && $e->getMessage() === 'order_unclear') {
                throw $e; // the summary stays taken, so that nobody can create the order a second time
            }
            $this->orderPreview->discard($id);
            if ($e instanceof ApiException && $e->getMessage() === 'total_changed') {
                $totals = $e->getDetails()['totals'];
                throw new ApiException(409, 'total_changed', 'No order yet. Tell the customer the new total and shipping method and ask again. Then confirm with this new preview_id.', $this->savePreview($request, $totals) + ['summary' => $totals]);
            }
            throw $e;
        }
        $this->orderPreview->finish($id, (int) $order->getId());

        return $this->orderCreated($order);
    }

    /** Remembers what the customer sees: only this total and this shipping method can become an order. */
    private function savePreview(array $request, array $totals): array
    {
        return [
            'preview_id' => $this->orderPreview->store(
                ['total' => $totals['total'], 'currency' => $totals['currency'], 'shipping_method' => $totals['shipping_method']] + $request
            ),
            'expires_in_seconds' => OrderPreview::TTL_SECONDS,
        ];
    }

    /** The same confirmation came again, for example because DoWaba did not get the first answer in time. */
    private function alreadyConfirmed(string $id): array
    {
        $preview = $this->orderPreview->find($id);
        if ($preview === null) {
            throw new ApiException(410, 'preview_expired', 'Make a new summary with mgm_order_preview and ask the customer again.');
        }
        if ($preview['state'] === 'done') {
            return $this->orderCreated($this->orderRepository->get($preview['payload']['order']));
        }
        if ($preview['late']) {
            // The server stopped in the middle. The order may exist, a new summary could create it twice.
            throw new ApiException(409, 'order_unclear', OrderBuilder::UNCLEAR_NOTE);
        }
        throw new ApiException(409, 'order_in_progress', 'The order is being created. Call mgm_order_confirm again with the same preview_id in a few seconds. Do not make a new summary.');
    }

    private function orderCreated(OrderInterface $order): array
    {
        return ['status' => 200, 'body' => [
            'data' => [
                'order_id'             => (string) $order->getIncrementId(),
                'status'               => (string) ($order->getStatusLabel() ?: $order->getStatus()),
                'total'                => (float) $order->getGrandTotal(),
                'currency'             => (string) $order->getOrderCurrencyCode(),
                'payment_method'       => (string) $order->getPayment()->getMethodInstance()->getTitle(),
                'payment_instructions' => $this->orderBuilder->paymentInstructions($order),
            ],
            'note' => 'AI\'ya: sipariş numarasını ve toplamı müşteriye söyle. payment_instructions doluysa onu da ilet.',
        ]];
    }

    // ============================================================ helpers

    private function shapeProduct($product): array
    {
        $price = (float) $product->getPrice();
        $special = (float) $product->getSpecialPrice();
        $finalPrice = ($special > 0 && $special < $price) ? $special : $price;

        $store = $this->storeManager->getStore();
        $mediaBase = rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA), '/') . '/catalog/product';
        $imagePath = (string) $product->getData('image');
        $imageUrl = ($imagePath !== '' && $imagePath !== 'no_selection')
            ? $mediaBase . '/' . ltrim($imagePath, '/')
            : null;

        $url = method_exists($product, 'getProductUrl') ? (string) $product->getProductUrl() : '';
        if ($url === '') {
            $url = rtrim($store->getBaseUrl(), '/') . '/catalog/product/view/id/' . (int) $product->getId();
        }

        $stock = $this->stockQty((int) $product->getId());

        return [
            'product_id'     => (int) $product->getId(),
            'name'           => html_entity_decode((string) $product->getName(), ENT_QUOTES, 'UTF-8'),
            'sku'            => (string) $product->getSku(),
            'price'          => $finalPrice,
            'original_price' => $special > 0 ? $price : null,
            'currency'       => (string) $store->getCurrentCurrencyCode(),
            'stock'          => $stock,
            'in_stock'       => $stock > 0,
            'url'            => $url,
            'thumb'          => $imageUrl,
            'image'          => $imageUrl,
        ];
    }

    /**
     * All product images (media gallery) as {thumb, image} URL pairs — OpenCart
     * product_detail parity. Best-effort: a gallery read failure never breaks the
     * detail response. getUrl() is preferred; falls back to building the URL from
     * the raw 'file' path against the media base.
     *
     * @return array<int,array{thumb:string,image:string}>
     */
    private function shapeGallery($product): array
    {
        $gallery = [];
        try {
            $store = $this->storeManager->getStore();
            $mediaBase = rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA), '/') . '/catalog/product';
            $images = $product->getMediaGalleryImages();
            if ($images) {
                foreach ($images as $img) {
                    $url = (string) $img->getUrl();
                    if ($url === '') {
                        $file = (string) $img->getData('file');
                        if ($file === '' || $file === 'no_selection') {
                            continue;
                        }
                        $url = $mediaBase . '/' . ltrim($file, '/');
                    }
                    $gallery[] = ['thumb' => $url, 'image' => $url];
                }
            }
        } catch (\Throwable $e) {
            // best-effort — detail still returns without gallery
        }
        return $gallery;
    }

    /**
     * Flatten visible-on-front product attributes into name => value text.
     */
    private function shapeAttributes($product): array
    {
        $flat = [];
        try {
            $attributes = $product->getAttributes();
            foreach ($attributes as $attribute) {
                if (!$attribute->getIsVisibleOnFront()) {
                    continue;
                }
                $code = $attribute->getAttributeCode();
                if (in_array($code, ['name', 'price', 'special_price', 'description', 'short_description', 'image'], true)) {
                    continue;
                }
                $value = $attribute->getFrontend()->getValue($product);
                if ($value === null || $value === '' || is_array($value)) {
                    continue;
                }
                $label = (string) ($attribute->getStoreLabel() ?: $attribute->getDefaultFrontendLabel() ?: $code);
                $flat[$label] = is_scalar($value) ? (string) $value : '';
            }
        } catch (\Throwable $e) {
            // best-effort — detail response still returns without attributes
        }
        return $flat;
    }

    private function stockQty(int $productId): int
    {
        try {
            $stockItem = $this->stockRegistry->getStockItem($productId);
            return (int) $stockItem->getQty();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * The order with this number and this e-mail address. Only the number that the customer knows
     * (increment_id) is searched, not the internal entity_id: that one is easy to guess in every shop.
     */
    private function findOrder(string $orderId, string $email): ?OrderInterface
    {
        $collection = $this->orderCollectionFactory->create();
        $collection->addFieldToFilter('increment_id', $orderId);
        // Two stores of one Magento can use the same number, so every order with the number is compared.
        foreach ($collection as $order) {
            if (strtolower((string) $order->getCustomerEmail()) === $email) {
                return $order;
            }
        }

        return null;
    }

    /**
     * A placeholder ("-") in an imported order is not an e-mail address. Orders without an address get one
     * from this module (see OrderBuilder); the customer does not know it, so it proves nothing.
     * Version 0.1.1 wrote the same guest@dowaba.local into all of them.
     */
    private function isRealEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) !== false
            && !str_ends_with($email, '@dowaba.local') && !str_ends_with($email, '.invalid');
    }

    /**
     * Account ID of the customer who writes now, or the answer that explains why there is none.
     *
     * @return int|array
     */
    private function personInChat(array $p): int|array
    {
        $phone = $this->identity->verifiedPhone($p);
        if ($phone === '') {
            return ['status' => 403, 'body' => [
                'error'   => 'identity_not_verified',
                'message' => 'Customer data is available only on WhatsApp, where the phone number of the sender is proven. '
                    . 'For one order, ask for the order number and the e-mail address of the order and call mgm_order_status.',
            ]];
        }

        return $this->identity->findCustomerId($phone) ?? ['status' => 404, 'body' => [
            'error'   => 'customer_not_found',
            'message' => 'No single customer account has this WhatsApp number. Continue as with a new customer.',
        ]];
    }

    /** One text field. A list or an object counts as empty. */
    private function text(array $p, string $key): string
    {
        $value = $p[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function recentOrdersForCustomer(int $customerId): array
    {
        try {
            $collection = $this->orderCollectionFactory->create();
            $collection->addFieldToFilter('customer_id', $customerId);
            $collection->setOrder('entity_id', 'DESC');
            $collection->setPageSize(5);

            $orders = [];
            foreach ($collection as $order) {
                $orders[] = [
                    'order_id' => (string) $order->getIncrementId(),
                    'total'    => (float) $order->getGrandTotal(),
                    'currency' => (string) $order->getOrderCurrencyCode(),
                    'date'     => (string) $order->getCreatedAt(),
                ];
            }
            return $orders;
        } catch (\Throwable $e) {
            return [];
        }
    }
}
