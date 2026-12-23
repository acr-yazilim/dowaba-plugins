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

function settings(array $values): void
{
    global $magento;
    foreach ($values as $path => $value) {
        $magento->get(WriterInterface::class)->save($path, $value);
    }
    $magento->get(TypeListInterface::class)->cleanType('config');
}

function product(string $sku, float $price): int
{
    global $magento;
    $repository = $magento->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
    try {
        $product = $repository->get($sku, true, 0, true);
    } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
        $product = $magento->create(\Magento\Catalog\Model\Product::class);
        $product->setTypeId('simple')->setAttributeSetId(4)->setSku($sku)->setName("Dowatest $sku")->setPrice($price)
            ->setWebsiteIds([1])->setVisibility(4)->setStatus(1)->setWeight(1);
    }
    $product->setStockData(['use_config_manage_stock' => 1, 'qty' => 1000, 'is_in_stock' => 1]);
    return (int) $repository->save($product)->getId();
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
            ]);

            $collection = $magento->create(\Magento\Customer\Model\ResourceModel\Customer\Collection::class)
                ->addFieldToFilter('email', ['like' => '%@dwb-test.example']);
            foreach ($collection as $old) {
                $old->delete();
            }
            [$websiteId, $storeId] = secondWebsite();
            $products = [product('DWB-ONE', 100.0), product('DWB-TWO', 250.0)];
            // A new website makes the indexes invalid. Without the stock index no product can be bought.
            $magento->get(\Magento\Indexer\Model\Processor::class)->reindexAllInvalid();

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
                'key' => $key, 'products' => $products, 'ayse' => $ayse, 'second_store' => $storeId, 'php' => PHP_VERSION,
                'version' => $magento->get(\Magento\Framework\App\ProductMetadataInterface::class)->getVersion(),
            ];

        case 'settings': // {path: value}
            settings($args[0]);
            return true;

        case 'order_email': // order number
            return $db->fetchOne("SELECT customer_email FROM $orders WHERE increment_id = ?", [$args[0]]);

        case 'entity_id': // order number
            return $db->fetchOne("SELECT entity_id FROM $orders WHERE increment_id = ?", [$args[0]]);

        case 'change_order': // order number, {column: value}
            return $db->update($orders, $args[1], ['increment_id = ?' => $args[0]]);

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
