<?php
/**
 * DoWaba AI for PrestaShop - Update to version 0.3.0
 *
 * New: the screen on the module page and an entry in the menu. A shop that is already connected stays
 * connected, its API key does not change.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_0_3_0($module)
{
    // As in upgrade-0.2.10.php: the classes of the old version can still be in memory, so only a class that
    // is new in 0.3.0 may be used here.
    require_once dirname(__FILE__) . '/../classes/MenuEntry.php';

    foreach (['DOWABA_AI_SCREEN', 'DOWABA_AI_API_KEY_NEXT'] as $name) {
        if (false === Configuration::get($name)) {
            Configuration::updateValue($name, '');
        }
    }

    return DowabaMenuEntry::install();
}
