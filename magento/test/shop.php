<?php
/**
 * Helper for shop_test.py. Runs INSIDE the Magento container for the whole test, because loading Magento
 * takes seconds. It reads one command per line and answers with one line of JSON:
 *   ["order_email", "000000001"]   ->   #JSON#"ayse@dwb-test.example"
 *
 * Only for test shops: it creates an API key, products, customers and orders, and it changes settings.
 */

use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterfaceFactory;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;

require '/var/www/html/app/bootstrap.php';
$magento = \Magento\Framework\App\Bootstrap::create(BP, $_SERVER)->getObjectManager();
$magento->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');
$magento->get(\Magento\Framework\Registry::class)->register('isSecureArea', true); // needed to delete customers
$db = $magento->get(ResourceConnection::class)->getConnection();

/** A value of null deletes the setting. */
function settings(array $values, string $scope = 'default', int $scopeId = 0): void
{
    global $magento;
    $writer = $magento->get(WriterInterface::class);
    foreach ($values as $path => $value) {
        $value === null ? $writer->delete($path, $scope, $scopeId) : $writer->save($path, $value, $scope, $scopeId);
    }
    $magento->get(TypeListInterface::class)->cleanType('config');
}

function product(string $sku, float $price, int $quantity = 1000, array $websites = [1], string $name = 'Dowatest'): int
{
    global $magento;
    $repository = $magento->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
    try {
        $product = $repository->get($sku, true, 0, true);
    } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
        $product = $magento->create(\Magento\Catalog\Model\Product::class);
        $product->setTypeId('simple')->setAttributeSetId(4)->setSku($sku)->setName("$name $sku")->setPrice($price)
            ->setVisibility(4)->setStatus(1)->setWeight(1)->setTaxClassId(2);
    }
    $product->setWebsiteIds($websites)->setStockData(['use_config_manage_stock' => 1, 'qty' => $quantity, 'is_in_stock' => 1]);
    return (int) $repository->save($product)->getId();
}

/** The customer must choose an option of this product. */
function productWithOption(): int
{
    global $magento;
    $id = product('DWB-OPT', 30.0, name: 'Special');
    $product = $magento->create(\Magento\Catalog\Model\Product::class)->load($id);
    if (!$product->getOptions()) {
        $option = $magento->create(\Magento\Catalog\Api\Data\ProductCustomOptionInterfaceFactory::class)->create();
        $option->setTitle('Engraving')->setType('field')->setIsRequire(true)->setPrice(0)->setPriceType('fixed')->setProductSku('DWB-OPT');
        $product->setCanSaveCustomOptions(true)->setHasOptions(true)->setOptions([$option])->save();
    }
    return $id;
}

/** @param array $sizes SKU of a simple product => size. The customer chooses one of them. */
function configurable(string $sku, array $sizes): int
{
    global $magento;
    $repository = $magento->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
    $eav = $magento->get(\Magento\Eav\Setup\EavSetupFactory::class)->create(['setup' => $magento->create(\Magento\Setup\Module\DataSetup::class)]);
    if (!$eav->getAttributeId('catalog_product', 'dwb_size')) {
        $eav->addAttribute('catalog_product', 'dwb_size', ['type' => 'int', 'label' => 'Size', 'input' => 'select', 'required' => false, 'global' => 1,
            'user_defined' => true, 'apply_to' => 'simple', 'group' => 'General', 'option' => ['values' => array_values($sizes)]]);
        $magento->get(\Magento\Eav\Model\Config::class)->clear();
    }
    $attribute = $magento->get(\Magento\Eav\Model\Config::class)->getAttribute('catalog_product', 'dwb_size');
    $values = $children = [];
    foreach ($sizes as $child => $size) {
        $simple = $repository->get($child, true, 0, true);
        $option = $attribute->setStoreId(0)->getSource()->getOptionId($size);
        $repository->save($simple->setCustomAttribute('dwb_size', $option)->setVisibility(1));
        $children[] = $simple->getId();
        $values[] = ['label' => $size, 'attribute_id' => $attribute->getId(), 'value_index' => $option];
    }
    product($sku, 0.0, name: 'Special');
    $product = $repository->get($sku, true, 0, true);
    $options = $magento->get(\Magento\ConfigurableProduct\Helper\Product\Options\Factory::class)
        ->create([['attribute_id' => $attribute->getId(), 'code' => 'dwb_size', 'label' => 'Size', 'position' => 0, 'values' => $values]]);
    $product->setTypeId('configurable')->getExtensionAttributes()->setConfigurableProductOptions($options)->setConfigurableProductLinks($children);
    return (int) $repository->save($product)->getId();
}

/** Special price of a product. Dates like "+1 day"; null = no limit. A price of null removes it. */
function specialPrice(string $sku, ?float $price, ?string $from = null, ?string $to = null): void
{
    global $magento;
    $date = fn(?string $when): ?string => $when ? date('Y-m-d 00:00:00', strtotime($when)) : null;
    $product = $magento->create(\Magento\Catalog\Model\Product::class)->setStoreId(0);
    $product->load($product->getIdBySku($sku));
    $product->setSpecialPrice($price)->setSpecialFromDate($date($from))->setSpecialToDate($date($to))->save();
}

/** Catalog rule: this percentage off for one product. 0 removes the rule. */
function catalogRule(string $sku, int $percent): void
{
    global $magento, $db;
    $db->delete($db->getTableName('catalogrule'), "name = 'dwb'");
    if ($percent) {
        $rule = $magento->create(\Magento\CatalogRule\Model\Rule::class)->setData(['name' => 'dwb', 'is_active' => 1, 'website_ids' => [1],
            'customer_group_ids' => [0], 'simple_action' => 'by_percent', 'discount_amount' => $percent, 'stop_rules_processing' => 0]);
        $rule->getConditions()->loadArray(['type' => \Magento\CatalogRule\Model\Rule\Condition\Combine::class, 'value' => '1', 'aggregator' => 'all',
            'conditions' => [['type' => \Magento\CatalogRule\Model\Rule\Condition\Product::class, 'attribute' => 'sku', 'operator' => '==', 'value' => $sku]]]);
        $rule->save();
    }
    $magento->create(\Magento\CatalogRule\Model\Indexer\IndexBuilder::class)->reindexFull();
}

function reindex(string ...$indexes): void
{
    global $magento;
    foreach ($indexes as $index) {
        $magento->create(\Magento\Indexer\Model\Indexer::class)->load($index)->reindexAll();
    }
}

/** Stock first: the price index leaves out products that are sold out. */
function reindexStock(): void
{
    reindex(...array_filter(['cataloginventory_stock', hasInventory() ? 'inventory' : null, 'catalog_product_price']));
}

/** Does this shop have the modules for several stocks (MSI)? */
function hasInventory(): bool
{
    global $magento;
    return $magento->get(\Magento\Framework\Module\Manager::class)->isEnabled('Magento_InventorySalesApi');
}

/**
 * Sells the products of the first website from two warehouses.
 *
 * @param array $quantities SKU => [quantity in the default warehouse, quantity in the west]. Empty = one warehouse again.
 */
function twoWarehouses(array $quantities): void
{
    global $magento;
    // Magento saves only an object that says it has changes.
    $new = fn(string $class, array $data) => $magento->create('Magento\\' . $class, ['data' => $data])->setDataChanges(true);
    $stocks = $magento->get(\Magento\InventoryApi\Api\StockRepositoryInterface::class);
    $sell = function ($stock, string ...$websites) use ($stocks, $new): int {
        $stock->getExtensionAttributes()->setSalesChannels(array_map(
            fn(string $website) => $new('InventorySalesApi\Api\Data\SalesChannelInterface', ['type' => 'website', 'code' => $website]),
            $websites
        ));
        return (int) $stocks->save($stock);
    };
    foreach ($stocks->getList()->getItems() as $old) {
        if ($old->getName() === 'dwb') {
            $sell($stocks->get(1), 'base', 'dwb_second');
            $stocks->deleteById((int) $old->getStockId());
        }
    }
    if ($quantities) {
        // Magento keeps the default warehouse for the default stock.
        foreach (['dwb_east', 'dwb_west'] as $code) {
            $magento->get(\Magento\InventoryApi\Api\SourceRepositoryInterface::class)->save($new('InventoryApi\Api\Data\SourceInterface',
                ['source_code' => $code, 'name' => $code, 'enabled' => true, 'country_id' => 'TR', 'postcode' => '35000']));
        }
        $stockId = $sell($new('InventoryApi\Api\Data\StockInterface', ['name' => 'dwb']), 'base');
        $links = $items = [];
        foreach (['dwb_east', 'dwb_west'] as $place => $code) {
            $links[] = $new('InventoryApi\Api\Data\StockSourceLinkInterface', ['source_code' => $code, 'stock_id' => $stockId, 'priority' => $place + 1]);
            foreach ($quantities as $sku => $quantity) {
                $items[] = $new('InventoryApi\Api\Data\SourceItemInterface',
                    ['source_code' => $code, 'sku' => $sku, 'quantity' => $quantity[$place], 'status' => (int) ($quantity[$place] > 0)]);
            }
        }
        $magento->get(\Magento\InventoryApi\Api\StockSourceLinksSaveInterface::class)->execute($links);
        $magento->get(\Magento\InventoryApi\Api\SourceItemsSaveInterface::class)->execute($items);
    }
    reindexStock();
}

/** 10% discount if the customer pays by bank transfer. */
function bankTransferDiscount(bool $active): void
{
    global $magento, $db;
    $db->delete($db->getTableName('salesrule'), "name = 'dwb'");
    if ($active) {
        $rule = $magento->create(\Magento\SalesRule\Model\Rule::class)->setData(['name' => 'dwb', 'is_active' => 1, 'website_ids' => [1],
            'customer_group_ids' => [0], 'coupon_type' => 1, 'simple_action' => 'by_percent', 'discount_amount' => 10]);
        $rule->getConditions()->loadArray(['type' => \Magento\SalesRule\Model\Rule\Condition\Combine::class, 'value' => '1', 'aggregator' => 'all',
            'conditions' => [['type' => \Magento\SalesRule\Model\Rule\Condition\Address::class, 'attribute' => 'payment_method', 'operator' => '==', 'value' => 'banktransfer']]]);
        $rule->save();
    }
}

/** 19% tax for deliveries to Germany. */
function germanTax(): void
{
    global $magento, $db;
    if ($db->fetchOne('SELECT 1 FROM ' . $db->getTableName('tax_calculation_rate') . " WHERE code = 'dwb-de'")) {
        return;
    }
    $rate = $magento->create(\Magento\Tax\Model\Calculation\Rate::class)
        ->setData(['code' => 'dwb-de', 'tax_country_id' => 'DE', 'tax_region_id' => 0, 'tax_postcode' => '*', 'rate' => 19])->save();
    $magento->create(\Magento\Tax\Model\Calculation\Rule::class)->setData(['code' => 'dwb-de', 'priority' => 0, 'position' => 0,
        'customer_tax_class_ids' => [3], 'product_tax_class_ids' => [2], 'tax_rate_ids' => [$rate->getId()]])->save();
}

/** Does the module accept the address of this store? */
function fixedAddress(int $storeId, ?\Magento\Framework\App\Config\ConfigSourceInterface $settings = null): string
{
    global $magento;
    $store = $magento->create(\Magento\Store\Model\Store::class)->load($storeId);
    $store->setCode(strtoupper($store->getCode()));
    $cache = $magento->get(TypeListInterface::class);
    $cache->cleanType('config');
    try {
        $magento->create(\Dowaba\AiConnector\Model\StoreUrl::class, $settings ? ['rawConfig' => $settings] : [])->base($store);
        return 'accepted';
    } catch (\Dowaba\AiConnector\Model\Api\ApiException $e) {
        return $e->getMessage();
    } finally {
        $cache->cleanType('config');
    }
}

/** Second website of the same Magento, with its own customer accounts. */
function secondWebsite(): array
{
    global $magento;
    $website = $magento->create(\Magento\Store\Model\Website::class)->load('dwb_second', 'code');
    if (!$website->getId()) {
        $website->setCode('dwb_second')->setName('Second')->save();
        $group = $magento->create(\Magento\Store\Model\Group::class)->setWebsiteId($website->getId())->setName('Second')
            ->setCode('dwb_second')->setRootCategoryId(2)->save();
        $store = $magento->create(\Magento\Store\Model\Store::class)->setCode('dwb_second')->setName('Second')
            ->setWebsiteId($website->getId())->setGroupId($group->getId())->setIsActive(1)->save();
        $group->setDefaultStoreId($store->getId())->save();
        $website->setDefaultGroupId($group->getId())->save();
        $magento->get(\Magento\Store\Model\StoreManagerInterface::class)->reinitStores();
    }
    $storeIds = $magento->create(\Magento\Store\Model\Website::class)->load('dwb_second', 'code')->getStoreIds();
    return [(int) $website->getId(), (int) reset($storeIds)];
}

/** @param array $addresses [first name, last name, phone, country] */
function customer(string $name, string $first, string $last, array $addresses, int $websiteId = 1, int $storeId = 1): int
{
    global $magento;
    $customer = $magento->get(CustomerInterfaceFactory::class)->create();
    $customer->setEmail("$name@dwb-test.example")->setFirstname($first)->setLastname($last)
        ->setWebsiteId($websiteId)->setStoreId($storeId)->setGroupId(1);
    $id = (int) $magento->get(CustomerRepositoryInterface::class)->save($customer)->getId();
    foreach ($addresses as [$toFirst, $toLast, $phone, $country]) {
        $address = $magento->get(AddressInterfaceFactory::class)->create();
        $address->setCustomerId($id)->setFirstname($toFirst)->setLastname($toLast)->setTelephone($phone)
            ->setCountryId($country)->setCity('Testville')->setPostcode('34000')->setStreet(['Test 1']);
        if ($country === 'DE') {
            $address->setRegionId(82); // Germany needs a region
        }
        $magento->get(AddressRepositoryInterface::class)->save($address);
    }
    return $id;
}

function run(string $action, array $args)
{
    global $magento, $db;
    $orders = $db->getTableName('sales_order');

    switch ($action) {
        case 'prepare':
            $key = 'mgm_' . bin2hex(random_bytes(32));
            settings([
                'dowaba_ai/general/status' => 1, 'dowaba_ai/scope/read' => 1, 'dowaba_ai/scope/write' => 1,
                'dowaba_ai/general/api_key_hash' => hash('sha256', $key), 'dowaba_ai/general/api_key_prefix' => substr($key, 0, 12),
                'system/smtp/disable' => 1,        // no e-mail may leave the test shop
                'customer/account_share/scope' => 1, // the default: every website has its own accounts
                'dowaba_ai/general/ip_whitelist' => '', 'dowaba_ai/general/manifest_base_url' => '', 'web/url/redirect_to_base' => 1,
                'general/country/default' => 'TR', 'general/country/allow' => 'TR,DE,GB,AT', 'general/region/state_required' => 'DE',
                'carriers/flatrate/active' => 1, 'carriers/flatrate/price' => 7.5, 'carriers/flatrate/type' => 'O',
                'carriers/flatrate/sallowspecific' => 0, 'carriers/freeshipping/active' => 0, 'sales/minimum_order/active' => 0,
                'payment/checkmo/active' => 1, 'payment/cashondelivery/active' => 0, 'payment/banktransfer/active' => 0,
                'currency/options/allow' => 'TRY', 'currency/options/default' => 'TRY', 'checkout/options/guest_checkout' => 1,
                'tax/defaults/country' => 'TR', 'tax/calculation/price_includes_tax' => 0, 'tax/display/type' => 1,
                'sales_email/general/async_sending' => 0, 'sales_email/order/copy_to' => null, 'sales_email/shipment/copy_to' => null,
            ]);
            if (hasInventory()) {
                $db->delete($db->getTableName('inventory_reservation')); // pieces in the orders of earlier tests
                twoWarehouses([]);
            }
            germanTax();

            $collection = $magento->create(\Magento\Customer\Model\ResourceModel\Customer\Collection::class)
                ->addFieldToFilter('email', ['like' => '%@dwb-test.example']);
            foreach ($collection as $old) {
                $old->delete();
            }
            [$websiteId, $storeId] = secondWebsite();
            $products = [product('DWB-ONE', 100.0), product('DWB-TWO', 250.0)];
            $special = ['few' => product('DWB-FEW', 10.0, 3, name: 'Special'), 'elsewhere' => product('DWB-ELSE', 10.0, 10, [$websiteId], 'Special'), 'option' => productWithOption(),
                'free' => product('DWB-FREE', 0.0, name: 'Special')];
            bankTransferDiscount(false);
            catalogRule('DWB-ONE', 0);
            specialPrice('DWB-ONE', null);
            // A new website makes the indexes invalid. Without the stock index no product can be bought.
            $magento->get(\Magento\Indexer\Model\Processor::class)->reindexAllInvalid();
            $magento->get(\Magento\Framework\Indexer\IndexerRegistry::class)->get('cataloginventory_stock')->reindexAll();

            $ayse = customer('ayse', 'Ayşe', 'Yılmaz', [['AYŞE', 'YILMAZ', '0532 111 22 33', 'TR']]);
            // The same last digits in another country. This is another number.
            customer('greta', 'Greta', 'Stein', [['Greta', 'Stein', '0532 1112233', 'DE']]);
            // Own address, and a gift to Fatma.
            customer('ali', 'Ali', 'Veli', [['Ali', 'Veli', '+90 (533) 222 33 44', 'TR'], ['Fatma', 'Kaya', '0534 333 44 55', 'TR']]);
            // One number in two accounts.
            customer('can1', 'Can', 'Demir', [['Can', 'Demir', '0535 444 55 66', 'TR']]);
            customer('can2', 'Can', 'Demir', [['Can', 'Demir', '905354445566', 'TR']]);
            // The same for a short number (Vienna).
            customer('eva1', 'Eva', 'Huber', [['Eva', 'Huber', '+43 1 51234', 'AT']]);
            customer('eva2', 'Eva', 'Huber', [['Eva', 'Huber', '01 51234', 'AT']]);
            $closed = customer('ece', 'Ece', 'Ak', [['Ece', 'Ak', '0536 555 66 77', 'TR']]);
            $db->update($db->getTableName('customer_entity'), ['is_active' => 0], ['entity_id = ?' => $closed]);
            customer('mert', 'Mert', 'Su', [['Mert', 'Su', '0537 666 77 88', 'TR']], $websiteId, $storeId);

            $cart = $magento->create(\Magento\Quote\Model\QuoteFactory::class)->create();
            $cart->setStoreId(1)->assignCustomer($magento->get(CustomerRepositoryInterface::class)->getById($ayse));
            $cart->addProduct($magento->get(\Magento\Catalog\Api\ProductRepositoryInterface::class)->getById($products[1], false, 1, true), 3);
            $cart->collectTotals()->save();

            return [
                'key' => $key, 'products' => $products, 'special' => $special, 'ayse' => $ayse, 'second_store' => $storeId, 'php' => PHP_VERSION,
                'version' => $magento->get(\Magento\Framework\App\ProductMetadataInterface::class)->getVersion(),
            ];

        case 'settings': // {path: value}, scope, ID of the scope
            settings(...$args);
            return true;

        case 'bank_transfer_discount': // true or false
            bankTransferDiscount($args[0]);
            return true;

        case 'special_price': // SKU, price, first day, last day
            specialPrice(...$args);
            return true;

        case 'catalog_rule': // SKU, percent
            catalogRule(...$args);
            return true;

        case 'currency_rate': // from, to, rate
            $db->insertOnDuplicate($db->getTableName('directory_currency_rate'), ['currency_from' => $args[0], 'currency_to' => $args[1], 'rate' => $args[2]]);
            return true;

        case 'choices': // a product in two sizes: 50 and 70
            product('DWB-S', 50.0, name: 'Special');
            product('DWB-L', 70.0, name: 'Special');
            $id = configurable('DWB-SIZES', ['DWB-S' => 'Small', 'DWB-L' => 'Large']);
            reindexStock();
            return $id;

        case 'stock_settings': // SKU, {column of the stock table: value}
            $product = $magento->get(\Magento\Catalog\Api\ProductRepositoryInterface::class)->get($args[0], true, 0, true);
            $magento->get(\Magento\Catalog\Api\ProductRepositoryInterface::class)->save($product->setStockData($args[1]));
            reindexStock();
            return true;

        case 'download': // a product that the customer gets as a file; its ID
            $id = product('DWB-FILE', 5.0, name: 'Special');
            $product = $magento->create(\Magento\Catalog\Model\Product::class)->load($id);
            if ($product->getTypeId() !== 'downloadable') {
                $product->setTypeId('downloadable')->setLinksPurchasedSeparately(0)->save();
                $file = $magento->create(\Magento\Downloadable\Api\Data\File\ContentInterface::class)->setName('test.txt')->setFileData(base64_encode('test'));
                $link = $magento->create(\Magento\Downloadable\Api\Data\LinkInterface::class)->setTitle('File')->setLinkType('file')->setLinkFileContent($file)
                    ->setPrice(0)->setNumberOfDownloads(0)->setIsShareable(1)->setSortOrder(1);
                $magento->get(\Magento\Downloadable\Api\LinkRepositoryInterface::class)->save('DWB-FILE', $link);
            }
            reindexStock();
            return $id;

        case 'send': // an e-mail of another module: to, blind copy
            $mail = $magento->create(\Magento\Framework\Mail\Template\TransportBuilder::class)
                ->setTemplateIdentifier('contact_email_email_template')->setTemplateOptions(['area' => 'frontend', 'store' => 1])
                ->setTemplateVars(['data' => new \Magento\Framework\DataObject(['name' => 'Test'])])->setFromByScope('general')->addTo($args[0]);
            if (isset($args[1])) {
                $mail->addBcc($args[1]);
            }
            $mail->getTransport()->sendMessage();
            return true;

        case 'has_inventory':
            return hasInventory();

        case 'two_warehouses': // {SKU: [quantity, quantity]}
            twoWarehouses($args[0]);
            return true;

        case 'send_emails': // the job that sends the e-mails of new orders when the shop does not send them at once
            $magento->create('SalesOrderSendEmailsCron')->execute();
            return true;

        case 'ship': // order number; the customer gets an e-mail about it
            $order = $magento->create(\Magento\Sales\Model\Order::class)->loadByIncrementId($args[0]);
            return (int) $magento->create(\Magento\Sales\Api\ShipOrderInterface::class)->execute($order->getId(), [], true);

        case 'order_email': // order number
            return $db->fetchOne("SELECT customer_email FROM $orders WHERE increment_id = ?", [$args[0]]);

        case 'entity_id': // order number
            return $db->fetchOne("SELECT entity_id FROM $orders WHERE increment_id = ?", [$args[0]]);

        case 'change_order': // order number, {column: value}
            return $db->update($orders, $args[1], ['increment_id = ?' => $args[0]]);

        case 'order_row': // order number, table (sales_order, sales_order_address)
            $column = $args[1] === 'sales_order' ? 'entity_id' : 'parent_id';
            return $db->fetchRow("SELECT t.* FROM {$db->getTableName($args[1])} t JOIN $orders o ON o.entity_id = t.$column WHERE o.increment_id = ?", [$args[0]]);

        case 'count': // table
            return (int) $db->fetchOne('SELECT COUNT(*) FROM ' . $db->getTableName($args[0]));

        case 'preview': // summary ID
            return $db->fetchRow('SELECT * FROM ' . $db->getTableName('dowaba_ai_preview') . ' WHERE preview_id = ?', [$args[0]]);

        case 'cron': // the job that deletes old summaries, as Magento finds it in its settings
            $job = $magento->get(\Magento\Cron\Model\ConfigInterface::class)->getJobs()['default']['dowaba_ai_delete_previews'];
            $magento->get($job['instance'])->{$job['method']}();
            return $job['schedule'];

        case 'change_preview': // summary ID, {column: value}
            return $db->update($db->getTableName('dowaba_ai_preview'), $args[1], ['preview_id = ?' => $args[0]]);

        case 'break_after_order': // the shop saves the order and then fails, like a broken mail or ERP module
            $db->query('DROP TRIGGER IF EXISTS dwb_break');
            if ($args[0]) {
                $db->getConnection()->exec('CREATE TRIGGER dwb_break BEFORE UPDATE ON ' . $db->getTableName('quote')
                    . " FOR EACH ROW IF NEW.is_active = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'dwb'; END IF");
            }
            return true;

        case 'base_url': // new value; returns the old one
            $where = "path = 'web/unsecure/base_url' AND scope = 'default'";
            $old = $db->fetchOne('SELECT value FROM ' . $db->getTableName('core_config_data') . " WHERE $where");
            $db->update($db->getTableName('core_config_data'), ['value' => $args[0]], $where);
            $magento->get(\Magento\Framework\App\Cache\Manager::class)->clean(['config', 'full_page']);
            return $old;

        case 'environment': // address of the shop, given to the server as an environment variable: accepted or refused?
            $_ENV['CONFIG__DEFAULT__WEB__UNSECURE__BASE_URL'] = $args[0];
            $answer = fixedAddress(1);
            unset($_ENV['CONFIG__DEFAULT__WEB__UNSECURE__BASE_URL']);
            return $answer;

        case 'store_without_address': // store ID. Its code has capital letters, Magento saves the settings under small ones
            settings(['web/unsecure/base_url' => '{{base_url}}'], 'stores', $args[0]);
            $answer = fixedAddress($args[0]);
            settings(['web/unsecure/base_url' => null], 'stores', $args[0]);
            return $answer;

        case 'address_with_settings': // store ID, address under the exact code, address under the code in small letters
            $code = strtoupper($magento->create(\Magento\Store\Model\Store::class)->load($args[0])->getCode());
            $web = fn(string $address): array => ['web' => ['secure' => ['base_url' => $address, 'base_link_url' => '{{secure_base_url}}']]];
            return fixedAddress($args[0], new class (['stores' => [$code => $web($args[1]), strtolower($code) => $web($args[2])]]) implements \Magento\Framework\App\Config\ConfigSourceInterface {
                public function __construct(private readonly array $settings)
                {
                }

                public function get($path = '')
                {
                    return $this->settings;
                }
            });

        case 'address_seconds': // how long the answer about the address is kept
            $kept = $magento->get(\Magento\Framework\App\Cache\Type\Config::class)->getLowLevelFrontend()->getMetadatas('DOWABA_AI_FIXED_ADDRESS_1');
            return $kept['expire'] - $kept['mtime'];

        case 'message': // class of an exception: what the assistant reads when the shop refuses the order with it
            $error = new $args[0](__('dwb'));
            return (fn() => $this->refused($error)->getDetails())->call($magento->get(\Dowaba\AiConnector\Model\OrderBuilder::class));

        case 'admin': // a new administrator of the test shop, true = one who may only see orders
            $name = ($args[0] ?? false) ? 'dwb-orders' : 'dwb-test';
            $roleId = 1;
            if ($name === 'dwb-orders') {
                $role = $magento->create(\Magento\Authorization\Model\Role::class)->load($name, 'role_name');
                $role->addData(['role_name' => $name, 'parent_id' => 0, 'role_type' => 'G', 'user_type' => 2])->save();
                $magento->create(\Magento\Authorization\Model\Rules::class)->setRoleId($role->getId())
                    ->setResources(['Magento_Backend::admin', 'Magento_Backend::dashboard', 'Magento_Sales::sales', 'Magento_Sales::sales_order'])->saveRel();
                $roleId = $role->getId();
            }
            $password = 'a1' . bin2hex(random_bytes(12));
            $user = $magento->create(\Magento\User\Model\User::class)->loadByUsername($name);
            $user->addData(['username' => $name, 'firstname' => 'Test', 'lastname' => 'Admin', 'email' => "$name@dwb-test.example",
                'password' => $password, 'is_active' => 1])->setRoleId($roleId)->save();
            return ['user' => $name, 'password' => $password];

        case 'change_product': // SKU, attributes, store view. Without a store view: the value of all of them, also where one had its own.
            $id = (int) $magento->create(\Magento\Catalog\Model\Product::class)->getIdBySku($args[0]);
            foreach (isset($args[2]) ? [] : array_keys($args[1]) as $code) {
                $attribute = $magento->get(\Magento\Eav\Model\Config::class)->getAttribute('catalog_product', $code);
                $db->delete($attribute->getBackendTable(), ['entity_id = ?' => $id, 'attribute_id = ?' => $attribute->getId(), 'store_id > 0']);
            }
            $magento->create(\Magento\Catalog\Model\Product\Action::class)->updateAttributes([$id], $args[1], $args[2] ?? 0);
            return $id;

        case 'key_hash':
            return $db->fetchOne('SELECT value FROM ' . $db->getTableName('core_config_data') . " WHERE path = 'dowaba_ai/general/api_key_hash'");

        case 'refused_lines': // of the last minute; true = delete them first
            $audit = $db->getTableName('dowaba_ai_audit');
            if ($args[0] ?? false) {
                $db->delete($audit, ['function_slug = ?' => 'refused']);
            }
            return (int) $db->fetchOne("SELECT COUNT(*) FROM $audit WHERE function_slug = 'refused'");

        case 'rename_table': // breaks a query, so that the shop answers with an error
            $db->query("RENAME TABLE {$args[0]} TO {$args[1]}");
            return true;

        case 'audit': // everything the module wrote to its table
            return $db->fetchAll('SELECT * FROM ' . $db->getTableName('dowaba_ai_audit') . ' ORDER BY audit_id DESC LIMIT 500');
    }
    throw new InvalidArgumentException("unknown action $action");
}

while (($line = fgets(STDIN)) !== false) {
    $command = json_decode($line, true);
    try {
        $result = run((string) array_shift($command), $command);
    } catch (Throwable $e) {
        $result = ['exception' => get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()];
    }
    echo '#JSON#', json_encode($result, JSON_UNESCAPED_UNICODE), "\n";
}
