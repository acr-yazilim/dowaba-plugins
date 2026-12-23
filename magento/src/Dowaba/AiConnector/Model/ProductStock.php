<?php
/**
 * Dowaba AI Connector — how many pieces of a product can be sold now.
 *
 * With the modules for several stocks (MSI), Magento adds up all warehouses of the website and subtracts the orders that
 * are not shipped yet. It gives this number as the stock status; the stock item knows only the default warehouse.
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Model;

use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\Module\Manager as Modules;

class ProductStock
{
    public function __construct(
        private readonly StockRegistryInterface $stockRegistry,
        private readonly Modules $modules
    ) {
    }

    /** @return array{stock: ?int, in_stock: bool} stock null = the customer can order, but the shop does not count the pieces */
    public function read(int $productId): array
    {
        try {
            if (!$this->modules->isEnabled('Magento_InventorySalesApi')) {
                $quantity = (int) $this->stockRegistry->getStockItem($productId)->getQty();

                return ['stock' => $quantity, 'in_stock' => $quantity > 0];
            }

            $status = $this->stockRegistry->getStockStatus($productId);
            if (!$status->getStockStatus()) {
                return ['stock' => 0, 'in_stock' => false];
            }
            $quantity = (int) $status->getQty();

            return ['stock' => $quantity > 0 ? $quantity : null, 'in_stock' => true];
        } catch (\Throwable $e) {
            return ['stock' => 0, 'in_stock' => false];
        }
    }
}
