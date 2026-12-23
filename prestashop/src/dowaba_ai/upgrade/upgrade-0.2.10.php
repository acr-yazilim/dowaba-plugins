<?php
/**
 * DoWaba AI for PrestaShop - Update to version 0.2.10
 *
 * PrestaShop runs this once when a shop updates from an older version. The API key stays valid.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_0_2_10($module)
{
    if (PHP_VERSION_ID < 70100) {
        return false;
    }

    // PrestaShop can run this script while the classes of the OLD version are still in memory: PHP keeps a
    // loaded class until the request ends. So nothing here may use Dowaba_Ai, DowabaAuth or another class
    // of version 0.2.9. DowabaSchema is safe, because it is new in 0.2.10.
    require_once dirname(__FILE__) . '/../classes/Schema.php';
    if (!DowabaSchema::install()) {
        return false;
    }

    // Summaries of the old version have another format and could show a wrong total. They live 5 minutes.
    Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'dowaba_preview`');

    // Older help texts named two servers that DoWaba no longer uses. A shop that entered them
    // would refuse every request now, so the new addresses replace the old ones.
    $old = ['178.105.68.170', '49.13.120.112'];
    $new = ['116.202.235.124', '2a01:4f8:2b02:2d5::2'];
    $ips = preg_split('/[\s,;]+/', (string) Configuration::get('DOWABA_AI_IP_WHITELIST'), -1, PREG_SPLIT_NO_EMPTY);
    if (array_intersect($ips, $old)) {
        $ips = array_unique(array_merge(array_diff($ips, $old), $new));
        Configuration::updateValue('DOWABA_AI_IP_WHITELIST', implode(', ', $ips));
    }

    // 0: the module page asks the shop owner to connect once more, because the functions changed.
    Configuration::updateValue('DOWABA_AI_CONNECTED_REVISION', 0);

    return true;
}
