<?php
/**
 * Dowaba AI Connector — the products that this website sells.
 *
 * One rule for the search, for the answers about one product and for the order: the product is switched on and
 * belongs to this website. The search also needs a page that the customer can open.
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
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\Relation;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

class ShopProducts
{
    /** So many sizes and colours are read to find their main products. */
    private const MAX_CHOICES = 1000;

    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly CollectionFactory $collectionFactory,
        private readonly Visibility $visibility,
        private readonly Relation $relation,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /** @throws ApiException The website does not sell this product */
    public function get(int $productId): Product
    {
        return $this->sold(
            fn(int $storeId): Product => $this->productRepository->getById($productId, false, $storeId),
            ['product_id' => $productId]
        );
    }

    /** @throws ApiException The website does not sell this product */
    public function getBySku(string $sku): Product
    {
        return $this->sold(fn(int $storeId): Product => $this->productRepository->get($sku, false, $storeId), ['sku' => $sku]);
    }

    /**
     * Products whose name or SKU contains the text. One size or colour often has no page of its own; then the
     * customer gets the product in which they choose it.
     *
     * @return Product[]
     */
    public function find(string $text, int $limit): array
    {
        $products = $this->withText($this->withPage(), $text)->setPageSize($limit)->getItems();
        $free = $limit - count($products);
        if ($free > 0) {
            $choices = $this->withText($this->ofWebsite(), $text)
                ->addAttributeToFilter('visibility', Visibility::VISIBILITY_NOT_VISIBLE)
                ->getAllIds(self::MAX_CHOICES);
            $mainProducts = $choices ? array_merge(...$this->relation->getRelationsByChildren($choices)) : [];
            $missing = array_unique(array_diff($mainProducts, array_keys($products)));
            if ($missing) {
                $products += $this->withPage()->addIdFilter($missing)->setPageSize($free)->getItems();
            }
        }

        return array_values($products);
    }

    private function sold(callable $load, array $details): Product
    {
        $store = $this->storeManager->getStore();
        try {
            $product = $load((int) $store->getId());
        } catch (NoSuchEntityException $e) {
            $product = null;
        }
        if (!$product || $product->isDisabled() || !in_array((int) $store->getWebsiteId(), array_map('intval', $product->getWebsiteIds()), true)) {
            throw new ApiException(404, 'product_not_found', 'Search the product again.', $details);
        }

        return $product;
    }

    private function ofWebsite(): Collection
    {
        return $this->collectionFactory->create()
            ->addStoreFilter() // products of this website, with the values of this store view
            ->addAttributeToSelect(['name', 'sku', 'image', 'status', 'visibility', ...ProductPrice::ATTRIBUTES])
            ->addAttributeToFilter('status', Status::STATUS_ENABLED);
    }

    private function withPage(): Collection
    {
        return $this->ofWebsite()->addAttributeToFilter('visibility', ['in' => $this->visibility->getVisibleInSiteIds()]);
    }

    private function withText(Collection $products, string $text): Collection
    {
        $pattern = '%' . addcslashes($text, '%_\\') . '%'; // "AB_12" is one SKU, not "AB" and any letter and "12"

        return $products->addAttributeToFilter([
            ['attribute' => 'name', 'like' => $pattern],
            ['attribute' => 'sku', 'like' => $pattern],
        ]);
    }
}
