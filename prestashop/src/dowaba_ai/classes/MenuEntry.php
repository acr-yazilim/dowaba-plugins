<?php
/**
 * DoWaba AI for PrestaShop - Entry "DoWaba AI" in the menu of the back office
 *
 * The entry (a "tab" in PrestaShop) belongs to controllers/admin/AdminDowabaAiController.php. That controller
 * opens the module page and also answers the requests of the screen.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaMenuEntry
{
    public const CLASS_NAME = 'AdminDowabaAi';

    /** Safe to call more than once: PrestaShop repeats an upgrade script after a failed update. */
    public static function install(): bool
    {
        if (Tab::getIdFromClassName(self::CLASS_NAME)) {
            return true;
        }
        $tab = new Tab();
        $tab->class_name = self::CLASS_NAME;
        $tab->module = 'dowaba_ai';
        $tab->id_parent = (int) Tab::getIdFromClassName('AdminParentCustomerThreads'); // "Customer Service"
        $tab->active = true;
        foreach (Language::getLanguages(false) as $language) {
            $tab->name[(int) $language['id_lang']] = 'DoWaba AI';
        }

        return (bool) $tab->add();
    }

    public static function uninstall(): bool
    {
        $id = (int) Tab::getIdFromClassName(self::CLASS_NAME);

        return !$id || (new Tab($id))->delete();
    }
}
