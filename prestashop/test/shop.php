<?php
/**
 * Helper for shop_test.py. Runs INSIDE the PrestaShop container for the whole test, because loading
 * PrestaShop takes seconds. It reads one command per line and answers with one line of JSON:
 *   ["config", "DOWABA_AI_STATUS", 1]   ->   #JSON#{"ok":true}
 *
 * Only for test shops: it creates an API key, products, orders and changes settings.
 */
chdir('/var/www/html');
ini_set('memory_limit', '1G');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
$_SERVER['REQUEST_METHOD'] = 'GET';
require 'config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'dowaba_ai/dowaba_ai.php';
Shop::setContext(Shop::CONTEXT_ALL);
Context::getContext()->currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));


function one(string $sql)
{
    return Db::getInstance()->getValue($sql, false);
}

function run(string $action, array $args): array
{
    $db = Db::getInstance();
    $idLang = (int) Configuration::get('PS_LANG_DEFAULT');

    switch ($action) {
        case 'prepare':
            // No e-mail may leave the test shop.
            Configuration::updateValue('PS_MAIL_METHOD', 3);
            $context = Context::getContext();
            $context->employee = new Employee(1);
            $p = _DB_PREFIX_;

            // A product with one variant that is sold out.
            $idVariants = (int) one("SELECT id_product FROM {$p}product_attribute GROUP BY id_product HAVING COUNT(*) > 2 ORDER BY id_product");
            $variantIds = array_map('intval', array_column($db->executeS("SELECT id_product_attribute FROM {$p}product_attribute WHERE id_product = $idVariants ORDER BY id_product_attribute"), 'id_product_attribute'));
            StockAvailable::setQuantity($idVariants, $variantIds[0], 25);
            StockAvailable::setQuantity($idVariants, $variantIds[1], 0);

            // A simple product, and one that customers cannot see.
            $make = function (string $reference, float $price, bool $active, string $visibility) use ($idLang) {
                $id = (int) one('SELECT id_product FROM ' . _DB_PREFIX_ . "product WHERE reference = '" . pSQL($reference) . "'");
                $product = new Product($id ?: null);
                $product->reference = $reference;
                $product->price = $price;
                $product->active = $active;
                $product->visibility = $visibility;
                $product->id_tax_rules_group = (int) one('SELECT id_tax_rules_group FROM ' . _DB_PREFIX_ . 'product WHERE id_tax_rules_group > 0 ORDER BY id_product');
                $product->id_category_default = (int) Configuration::get('PS_HOME_CATEGORY');
                foreach (Language::getLanguages(false) as $language) {
                    $product->name[$language['id_lang']] = 'Dowatest ' . $reference;
                    $product->link_rewrite[$language['id_lang']] = 'dowatest-' . strtolower($reference);
                    $product->description[$language['id_lang']] = '<p>Zażółć "çığ" &amp; 5 &lt; 6</p>';
                }
                $product->save();
                $product->addToCategories([(int) Configuration::get('PS_HOME_CATEGORY')]);
                StockAvailable::setProductOutOfStock((int) $product->id, 0);
                StockAvailable::setQuantity((int) $product->id, 0, 10);
                Search::indexation(false, (int) $product->id);

                return (int) $product->id;
            };
            $simple = $make('DWB-SIMPLE', 20.0, true, 'both');
            $hidden = $make('DWB-HIDDEN', 20.0, false, 'both');
            $unlisted = $make('DWB-UNLISTED', 20.0, true, 'none');

            foreach (['DOWABA_AI_STATUS' => 1, 'DOWABA_AI_SCOPE_READ' => 1, 'DOWABA_AI_SCOPE_WRITE' => 1, 'DOWABA_AI_IP_WHITELIST' => '', 'DOWABA_AI_MANIFEST_BASE_URL' => '', 'PS_PURCHASE_MINIMUM' => 0, 'PS_GUEST_CHECKOUT_ENABLED' => 1] as $name => $value) {
                Configuration::updateValue($name, $value);
            }
            $country = new Country((int) Configuration::get('PS_COUNTRY_DEFAULT'), $idLang);
            $state = $db->getRow("SELECT name, iso_code FROM {$p}state WHERE active = 1 AND id_country = " . (int) $country->id);
            $result = [
                'key' => DowabaAuth::generateKey(),
                'version' => _PS_VERSION_,
                'php' => PHP_VERSION,
                'lang' => Language::getIsoById($idLang),
                'country' => $country->iso_code,
                'state' => $country->contains_states ? $state['name'] : '',
                'dni' => (bool) $country->need_identification_number,
                'currency' => (new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT')))->iso_code,
                'simple' => $simple, 'hidden' => $hidden, 'unlisted' => $unlisted,
                'with_variants' => $idVariants, 'variants' => $variantIds,
                'root' => Tools::getShopDomainSsl(true) . __PS_BASE_URI__,
                'categories' => (int) one("SELECT COUNT(*) FROM {$p}category WHERE active = 1 AND id_parent = " . (int) Configuration::get('PS_HOME_CATEGORY')),
            ];
            break;

        case 'config':
            Configuration::updateValue($args[0], $args[1]);
            $result = ['ok' => true];
            break;

        case 'product': // changes one field of a product, e.g. active or visibility
            $product = new Product((int) $args[0]);
            $product->{$args[1]} = $args[2];
            $product->save();
            $result = ['ok' => true];
            break;

        case 'sight': // products that a visitor finds only in some places, and one category for them. An empty list removes them.
            foreach ($db->executeS('SELECT DISTINCT id_product FROM ' . _DB_PREFIX_ . "product_lang WHERE link_rewrite = 'dowasight'", true, false) as $row) {
                (new Product((int) $row['id_product']))->delete();
            }
            foreach ($db->executeS('SELECT DISTINCT id_category FROM ' . _DB_PREFIX_ . "category_lang WHERE link_rewrite = 'dowasight'", true, false) as $row) {
                (new Category((int) $row['id_category']))->delete();
            }
            if (!$args[0]) {
                $result = ['ok' => true];
                break;
            }
            $texts = function (string $text): array {
                return array_fill_keys(array_column(Language::getLanguages(false), 'id_lang'), $text);
            };
            $home = (int) Configuration::get('PS_HOME_CATEGORY');
            $result = ['home' => $home];
            foreach (['open', 'closed'] as $name) {
                $category = new Category();
                $category->name = $texts("Zone $name");
                $category->link_rewrite = $texts('dowasight');
                $category->id_parent = $home;
                $category->active = true;
                $category->add();
                $result[$name] = (int) $category->id;
            }
            $db->delete('category_group', 'id_category = ' . $result['closed'] . ' AND id_group = ' . (int) Configuration::get('PS_UNIDENTIFIED_GROUP'));
            foreach ($args[0] as [$name, $visibility, $category, $description]) {
                $product = new Product();
                $product->reference = 'DWB-SIGHT';
                $product->price = 5;
                $product->visibility = $visibility;
                $product->id_category_default = $result[$category];
                $product->name = $texts($name);
                $product->link_rewrite = $texts('dowasight');
                $product->description = $texts($description);
                $product->add();
                // A product of the shop's main category is also in the closed one: the closed one must not tell that.
                $product->addToCategories('home' === $category ? [$home, $result['closed']] : [$result[$category]]);
                StockAvailable::setQuantity((int) $product->id, 0, 10);
                Search::indexation(false, (int) $product->id);
                $result['products'][$name] = (int) $product->id;
            }
            break;

        case 'variant': // gives a simple product its first variant, or removes it again
            $product = new Product((int) $args[0]);
            if ($args[1]) {
                $id = (int) $product->addAttribute(0, 0, 0, 0, [], 'DWB-FIRST', '', true);
                (new Combination($id))->setAttributes([(int) one('SELECT id_attribute FROM ' . _DB_PREFIX_ . 'attribute ORDER BY id_attribute')]);
                StockAvailable::setQuantity((int) $product->id, $id, 10);
            } else {
                $product->deleteProductAttributes();
                StockAvailable::setQuantity((int) $product->id, 0, 10);
            }
            $result = ['ok' => true];
            break;

        case 'visitors': // may people without an account open this category?
            $row = ['id_category' => (int) ($args[0] ?: Configuration::get('PS_HOME_CATEGORY')), 'id_group' => (int) Configuration::get('PS_UNIDENTIFIED_GROUP')];
            $args[1] ? $db->insert('category_group', $row, false, true, Db::INSERT_IGNORE) : $db->delete('category_group', "id_category = $row[id_category] AND id_group = $row[id_group]");
            $result = ['ok' => true];
            break;

        case 'stock':
            StockAvailable::setQuantity((int) $args[0], (int) $args[1], (int) $args[2]);
            $result = ['quantity' => StockAvailable::getQuantityAvailableByProduct((int) $args[0], (int) $args[1])];
            break;

        case 'price':
            $product = new Product((int) $args[0]);
            $product->price = (float) $args[1];
            $product->save();
            $result = ['ok' => true];
            break;

        case 'expire': // makes a preview old
            $db->execute('UPDATE `' . _DB_PREFIX_ . "dowaba_preview` SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE preview_id = '" . pSQL($args[0]) . "'");
            $result = ['changed' => $db->Affected_Rows()];
            break;

        case 'stuck': // the server stopped while it created this order, some time ago
            $db->execute('UPDATE `' . _DB_PREFIX_ . "dowaba_preview` SET state = 'processing', expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE preview_id = '" . pSQL($args[0]) . "'");
            $result = ['changed' => $db->Affected_Rows()];
            break;

        case 'reference': // gives an order another reference
            $db->update('orders', ['reference' => pSQL($args[1])], "reference = '" . pSQL($args[0]) . "'");
            $result = ['changed' => $db->Affected_Rows()];
            break;

        case 'preview':
            $result = $db->getRow('SELECT state, id_order, payload FROM `' . _DB_PREFIX_ . "dowaba_preview` WHERE preview_id = '" . pSQL($args[0]) . "'", false) ?: [];
            break;

        case 'preview_states': // what the clean-up does with summaries of every state
            $table = '`' . _DB_PREFIX_ . 'dowaba_preview`';
            $exists = function (string $id) use ($table): bool {
                DowabaOrderPreview::purgeExpired();

                return (bool) one("SELECT 1 FROM $table WHERE preview_id = '$id'");
            };
            $expires = function (string $id, int $seconds) use ($db, $table) {
                $db->execute("UPDATE $table SET expires_at = DATE_ADD(NOW(), INTERVAL $seconds SECOND) WHERE preview_id = '$id'");
            };
            $id = DowabaOrderPreview::store(['total' => 1]);
            $expires($id, 5); // the customer says yes in the last seconds
            $result = ['claimed' => ['total' => 1] === DowabaOrderPreview::claim($id), 'second_claim' => DowabaOrderPreview::claim($id)];
            $result['seconds_left'] = (int) one("SELECT TIMESTAMPDIFF(SECOND, NOW(), expires_at) FROM $table WHERE preview_id = '$id'");
            $expires($id, -60);
            $result['slow_order_kept'] = $exists($id);
            $expires($id, -90000);
            $result['crashed_order_kept'] = $exists($id);
            $id = DowabaOrderPreview::store(['total' => 1]);
            $expires($id, -1);
            $result['unanswered_kept'] = $exists($id);
            $id = DowabaOrderPreview::store(['total' => 1]);
            DowabaOrderPreview::finish($id, 1);
            $result['done_kept'] = $exists($id);
            $expires($id, -1);
            $result['old_done_kept'] = $exists($id);
            break;

        case 'break': // makes one part of the shop fail, or repairs it
            $on = $args[1];
            $table = _DB_PREFIX_ . 'dowaba_preview';
            $address = _PS_MODULE_DIR_ . 'dowaba_ai/classes/StoreUrl.php';
            if ('preview_table' === $args[0]) {
                $db->execute($on ? "RENAME TABLE `$table` TO `{$table}_off`" : "RENAME TABLE `{$table}_off` TO `$table`");
            } elseif ('manifest' === $args[0]) {
                $on ? copy($address, "$address.off") : rename("$address.off", $address);
                $on && file_put_contents($address, "<?php\nclass DowabaStoreUrl\n{\n    public static function base()\n    {\n        throw new RuntimeException('secret detail');\n    }\n}\n");
                touch($address);
            } else { // another module that crashes after the order is saved
                $folder = _PS_MODULE_DIR_ . 'dwbcrash';
                $id = (int) one('SELECT id_module FROM ' . _DB_PREFIX_ . "module WHERE name = 'dwbcrash'");
                if ($on) {
                    is_dir($folder) || mkdir($folder);
                    file_put_contents("$folder/dwbcrash.php", "<?php\nclass Dwbcrash extends Module\n{\n    public function __construct()\n    {\n        \$this->name = 'dwbcrash';\n        \$this->version = '1.0.0';\n        parent::__construct();\n    }\n\n    public function hookActionValidateOrder(\$params)\n    {\n        throw new Error('Mail to ' . \$params['customer']->email . ' failed');\n    }\n}\n");
                    $db->insert('module', ['name' => 'dwbcrash', 'active' => 1, 'version' => '1.0.0']);
                    $id = (int) $db->Insert_ID();
                    $idShop = (int) Configuration::get('PS_SHOP_DEFAULT');
                    $db->insert('module_shop', ['id_module' => $id, 'id_shop' => $idShop, 'enable_device' => 7]);
                    $db->insert('hook_module', ['id_module' => $id, 'id_shop' => $idShop, 'id_hook' => (int) one('SELECT id_hook FROM ' . _DB_PREFIX_ . "hook WHERE name = 'actionValidateOrder'"), 'position' => 99]);
                    foreach (Group::getGroups($idLang) as $group) {
                        $db->insert('module_group', ['id_module' => $id, 'id_shop' => $idShop, 'id_group' => (int) $group['id_group']]);
                    }
                } else {
                    foreach (['module', 'module_shop', 'hook_module', 'module_group'] as $table) {
                        $db->delete($table, 'id_module = ' . $id);
                    }
                }
            }
            $result = ['ok' => true];
            break;

        case 'clear_log': // from 9.2 on, PrestaShop does not write the same line twice: a second test run would find old lines
            $db->execute('DELETE FROM `' . _DB_PREFIX_ . "log` WHERE message LIKE 'DoWaba AI%' OR message LIKE 'Hook % of module dwbcrash failed%'");
            $result = ['done' => true];
            break;

        case 'shop_log': // lines of this module in Advanced Parameters > Logs
            $result = array_column($db->executeS('SELECT message FROM `' . _DB_PREFIX_ . "log` WHERE message LIKE 'DoWaba AI%' ORDER BY id_log", true, false), 'message');
            break;

        case 'hook_log': // from 9.2 on, PrestaShop itself catches and logs an error of another module
            $result = array_column($db->executeS('SELECT message FROM `' . _DB_PREFIX_ . "log` WHERE message LIKE 'Hook % of module dwbcrash failed%' ORDER BY id_log", true, false), 'message');
            break;

        case 'count':
            foreach (['orders', 'cart', 'address', 'customer', 'dowaba_preview', 'dowaba_audit'] as $table) {
                $result[$table] = (int) one('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . $table . '`');
            }
            break;

        case 'log': // counts the request log, optionally after a change of the lines of refused requests
            $table = '`' . _DB_PREFIX_ . 'dowaba_audit`';
            if ('age' === ($args[0] ?? '')) {
                $db->execute("UPDATE $table SET created_at = DATE_SUB(created_at, INTERVAL 61 SECOND) WHERE function_slug = 'refused'");
            }
            for ($i = 0; 'fill' === ($args[0] ?? '') && $i < $args[1]; ++$i) {
                $db->execute("INSERT INTO $table (function_slug, request_ip, status_code, created_at) VALUES ('refused', '192.0.2.1', 401, NOW())");
            }
            $result = [
                'all' => (int) one("SELECT COUNT(*) FROM $table"),
                'refused' => (int) one("SELECT COUNT(*) FROM $table WHERE function_slug = 'refused'"),
                'ip' => one("SELECT request_ip FROM $table ORDER BY audit_id DESC"),
            ];
            break;

        case 'order':
            $order = new Order((int) one('SELECT id_order FROM ' . _DB_PREFIX_ . "orders WHERE reference = '" . pSQL($args[0]) . "'"));
            $customer = new Customer((int) $order->id_customer);
            $address = new Address((int) $order->id_address_delivery);
            $result = [
                'id' => (int) $order->id, 'customer' => (int) $customer->id, 'email' => $customer->email, 'guest' => (bool) $customer->is_guest,
                'total' => (float) $order->total_paid, 'products' => (float) $order->total_products_wt, 'shipping' => (float) $order->total_shipping_tax_incl,
                'country' => Country::getIsoById((int) $address->id_country), 'postcode' => $address->postcode, 'city' => $address->city, 'address' => $address->address1,
                'phone' => $address->phone, 'module' => $order->module, 'state' => (int) $order->current_state, 'paid' => (bool) $order->hasBeenPaid(),
                'lines' => $db->executeS('SELECT product_id, product_attribute_id, product_quantity FROM ' . _DB_PREFIX_ . 'order_detail WHERE id_order = ' . (int) $order->id),
                'secure_key_ok' => $order->secure_key === $customer->secure_key,
            ];
            break;

        case 'address': // one more address of a customer: first name, last name, phone
            $address = new Address((int) one('SELECT id_address FROM ' . _DB_PREFIX_ . 'address WHERE id_customer = ' . (int) $args[0]));
            $address->id = null;
            list(, $address->firstname, $address->lastname, $address->phone) = $args;
            $address->alias = 'Other';
            $result = ['added' => $address->add()];
            break;

        case 'account': // registered customer with this e-mail, phone and country ('' = the address has no country)
            $id = (int) one('SELECT id_customer FROM ' . _DB_PREFIX_ . "customer WHERE is_guest = 0 AND email = '" . pSQL($args[0]) . "'");
            if (!$id) {
                $customer = new Customer();
                $customer->firstname = 'Maria';
                $customer->lastname = 'Rossi';
                $customer->email = $args[0];
                $customer->passwd = Tools::hash('irrelevant-test-value');
                $customer->add();
                $id = (int) $customer->id;
                $address = new Address();
                $address->id_customer = $id;
                $address->alias = 'Home';
                $address->firstname = 'Maria';
                $address->lastname = 'Rossi';
                $address->address1 = 'Test 1';
                $address->city = 'Test';
                $address->postcode = '20100';
                $address->dni = '12345678Z';
                $address->id_country = !empty($args[2]) ? (int) Country::getByIso($args[2]) : (int) Configuration::get('PS_COUNTRY_DEFAULT');
                $address->id_state = (int) one('SELECT id_state FROM ' . _DB_PREFIX_ . 'state WHERE id_country = ' . (int) $address->id_country);
                $address->add();
                // Written directly: an import can bring values that the address form refuses.
                $db->update('address', ['phone' => pSQL($args[1]), 'id_country' => '' === ($args[2] ?? null) ? 0 : (int) $address->id_country], 'id_address = ' . (int) $address->id);
            }
            $result = ['id' => $id];
            break;

        case 'crowd': // 200 addresses of a customer with this phone
            $result = ['added' => $db->execute('INSERT INTO ' . _DB_PREFIX_ . "address
                (id_customer, id_country, alias, firstname, lastname, address1, city, phone, date_add, date_upd)
                SELECT " . (int) $args[0] . ", 1, 'Crowd', 'Maria', 'Rossi', 'Test 1', 'Test', '" . pSQL($args[1]) . "', NOW(), NOW() FROM seq_1_to_200")];
            break;

        case 'open_cart': // the registered customer leaves a product in the cart
            $customer = new Customer((int) $args[0]);
            $cart = new Cart();
            $cart->id_customer = (int) $customer->id;
            $cart->secure_key = $customer->secure_key;
            $cart->id_currency = (int) Configuration::get('PS_CURRENCY_DEFAULT');
            $cart->id_lang = $idLang;
            $cart->add();
            Context::getContext()->cart = $cart;
            Context::getContext()->customer = $customer;
            $cart->updateQty(2, (int) $args[1]);
            $result = ['id' => (int) $cart->id];
            break;

        case 'key':
            $result = ['key' => DowabaAuth::generateKey()];
            break;

        case 'upgrade': // state of a shop that still has version 0.2.9
            $db->execute('ALTER TABLE `' . _DB_PREFIX_ . 'dowaba_preview` DROP COLUMN state, DROP COLUMN id_order');
            Configuration::updateValue('DOWABA_AI_IP_WHITELIST', '178.105.68.170, 203.0.113.9');
            $keyBefore = Configuration::get('DOWABA_AI_API_KEY_HASH');
            require_once _PS_MODULE_DIR_ . 'dowaba_ai/upgrade/upgrade-0.2.10.php';
            $done = upgrade_module_0_2_10(Module::getInstanceByName('dowaba_ai'));
            $again = upgrade_module_0_2_10(Module::getInstanceByName('dowaba_ai'));
            $result = [
                'done' => $done && $again,
                'columns' => array_column($db->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'dowaba_preview`'), 'Field'),
                'ips' => Configuration::get('DOWABA_AI_IP_WHITELIST'),
                'key_kept' => $keyBefore === Configuration::get('DOWABA_AI_API_KEY_HASH'),
            ];
            Configuration::updateValue('DOWABA_AI_IP_WHITELIST', '');
            break;

        case 'thumbnails': // hides or restores the resized photos
            foreach (glob(_PS_IMG_DIR_ . 'p/{,*/,*/*/,*/*/*/}*-*_default.jpg' . ('hide' === $args[0] ? '' : '.off'), GLOB_BRACE) as $file) {
                rename($file, 'hide' === $args[0] ? $file . '.off' : substr($file, 0, -4));
            }
            $result = ['ok' => true];
            break;

        case 'uninstall':
        case 'install':
            // PrestaShop hooks may ask for the employee who does it.
            Context::getContext()->employee = new Employee(1);
            if (version_compare(_PS_VERSION_, '1.7.6', '>=') && empty($GLOBALS['kernel'])) {
                // Newer versions install a module only inside the running back office application.
                $class = version_compare(_PS_VERSION_, '9.0.0', '>=') ? 'AdminKernel' : 'AppKernel';
                require_once _PS_ROOT_DIR_ . '/app/' . $class . '.php';
                $GLOBALS['kernel'] = new $class('prod', false);
                $GLOBALS['kernel']->boot();
            }
            $done = Module::getInstanceByName('dowaba_ai')->$action();
            $result = [
                'done' => $done,
                'settings' => (int) one('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . "configuration` WHERE name LIKE 'DOWABA%'"),
                'menu' => (int) one('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . "tab` WHERE class_name = 'AdminDowabaAi'"),
                'tables' => count($db->executeS("SHOW TABLES LIKE '" . _DB_PREFIX_ . "dowaba%'")),
            ];
            break;

        default:
            $result = ['error' => 'unknown action'];
    }

    return $result;
}

while ($line = fgets(STDIN)) {
    // The web server changed data in the meantime: forget what this process remembers.
    Cache::clean('*');
    Product::flushPriceCache();
    Configuration::loadConfiguration();
    $command = json_decode($line, true);
    try {
        $result = run(array_shift($command), $command);
    } catch (Throwable $e) {
        $result = ['exception' => $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine()];
    }
    echo "\n#JSON#" . json_encode($result) . "\n";
}
