{*
 * DoWaba AI for PrestaShop - Folds below the screen, first part
 *
 * getContent() of dowaba_ai.php puts the form of PrestaShop between this file and settings_end.tpl. So no
 * template has to print ready-made HTML.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 *}

<details id="dowaba-settings"{if $dowaba_settings_open} open{/if}>
    <summary>{l s='Settings' mod='dowaba_ai'}</summary>
