<?php
/**
 * Helper for upgrade_test.py. Runs INSIDE the PrestaShop container. It loads all classes of version 0.2.9
 * first and then runs the upgrade scripts of the newer versions, as it can happen in one request of the back
 * office. Argument: folder with the unpacked old module. Only for test shops.
 */
chdir('/var/www/html');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
$_SERVER['REQUEST_METHOD'] = 'GET';
require 'config/config.inc.php';
require $argv[1] . '/dowaba_ai/dowaba_ai.php';
foreach (['Auth', 'AuditLogger', 'OrderPreview', 'ScopeGuard'] as $class) {
    require $argv[1] . '/dowaba_ai/classes/' . $class . '.php';
}
Shop::setContext(Shop::CONTEXT_ALL);

$table = '`' . _DB_PREFIX_ . 'dowaba_preview`';
Db::getInstance()->execute('ALTER TABLE ' . $table . ' DROP COLUMN IF EXISTS state, DROP COLUMN IF EXISTS id_order');
Configuration::updateValue('DOWABA_AI_IP_WHITELIST', '178.105.68.170, 203.0.113.9');
Configuration::updateValue('DOWABA_AI_CONNECTED_REVISION', 2);

require _PS_MODULE_DIR_ . 'dowaba_ai/upgrade/upgrade-0.2.10.php';
require _PS_MODULE_DIR_ . 'dowaba_ai/upgrade/upgrade-0.3.0.php';
Configuration::deleteByName('DOWABA_AI_SCREEN');
(new Tab((int) Tab::getIdFromClassName('AdminDowabaAi')))->delete();
$module = new Dowaba_Ai();
$result = [
    'old_class' => '0.2.9' === $module->version && !method_exists('DowabaAuth', 'parseIps'),
    'done' => upgrade_module_0_2_10($module),
    'again' => upgrade_module_0_2_10($module), // PrestaShop repeats the script after a failed update
    'columns' => array_column(Db::getInstance()->executeS('SHOW COLUMNS FROM ' . $table), 'Field'),
    'ips' => Configuration::get('DOWABA_AI_IP_WHITELIST'),
    'revision' => (string) Configuration::get('DOWABA_AI_CONNECTED_REVISION'),
    'screen' => upgrade_module_0_3_0($module) && upgrade_module_0_3_0($module),
    'screen_setting' => Configuration::get('DOWABA_AI_SCREEN'),
    'menu' => (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . "tab` WHERE class_name = 'AdminDowabaAi'"),
];
echo '#JSON#' . json_encode($result);
