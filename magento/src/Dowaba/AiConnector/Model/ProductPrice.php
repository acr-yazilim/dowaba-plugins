<?php
/**
 * Dowaba AI Connector — the price that the assistant tells the customer.
 *
 * It must be the price of the order: with the discounts that are valid today, with tax and in the currency of the
 * shop window. Magento calculates it, this class only reads it.
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Model;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Catalog\Pricing\Price\RegularPrice;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Tax\Api\TaxCalculationInterface;
use Magento\Tax\Model\Config as TaxConfig;
use Magento\Tax\Pricing\Adjustment as TaxAdjustment;

class ProductPrice
{
    /** Product attributes that a list must load, so that Magento can calculate the price. */
    public const ATTRIBUTES = ['price', 'special_price', 'special_from_date', 'special_to_date', 'tax_class_id', 'price_type', 'price_view'];

    public function __construct(
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly TaxConfig $taxConfig,
        private readonly TaxCalculationInterface $taxCalculation
    ) {
    }

    /** @return array<string,mixed> price fields of the answer */
    public function read(Product $product): array
    {
        $prices = $product->getPriceInfo();
        $final = $prices->getPrice(FinalPrice::PRICE_CODE)->getAmount();
        $shown = (float) $final->getValue();
        $normal = (float) $prices->getPrice(RegularPrice::PRICE_CODE)->getAmount()->getValue();
        $hasChoices = (bool) $product->isComposite();
        if ($hasChoices && $shown <= 0) {
            return ['price' => null, 'original_price' => null]; // all choices are sold out. 0 would mean "free".
        }

        // The order always has prices with tax. Magento leaves the tax out only if the shop enters and shows prices without it.
        $tax = $final->hasAdjustment(TaxAdjustment::ADJUSTMENT_CODE)
            ? 0.0
            : (float) $this->taxCalculation->getCalculatedRate((int) $product->getTaxClassId()) / 100;
        $price = round($shown * (1 + $tax), 2);
        $answer = [
            'price'          => $price,
            'original_price' => $normal > $shown ? round($normal * (1 + $tax), 2) : null,
            // The cheapest choice; another size, or an option like engraving, can cost more.
            'price_from'     => $hasChoices || (bool) $product->getData('required_options'),
            'currency'       => (string) $this->priceCurrency->getCurrency()->getCurrencyCode(),
        ];

        $withoutTax = round((float) $final->getValue(TaxAdjustment::ADJUSTMENT_CODE), 2);
        if ($withoutTax < $price && $this->taxConfig->getPriceDisplayType() === TaxConfig::DISPLAY_TYPE_EXCLUDING_TAX) {
            $answer['price_without_tax'] = $withoutTax; // the customer sees this one on the website
        }

        return $answer;
    }
}
