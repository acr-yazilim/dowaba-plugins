{*
 * DoWaba AI for PrestaShop - Screen of the module page
 *
 * views/js/screen.js draws everything inside #dowaba-screen. It gets its texts and its start values as JSON
 * from the attribute data-config, made by DowabaScreen::pageData().
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 *}

<div id="dowaba-screen" data-config="{$dowaba_screen|escape:'html':'UTF-8'}">
    <noscript>{l s='Please switch on JavaScript in your browser to use this page.' mod='dowaba_ai'}</noscript>
</div>

{if $dowaba_owner}
<details id="dowaba-settings"{if $dowaba_settings_open} open{/if}>
    <summary>{l s='Settings' mod='dowaba_ai'}</summary>
    {$dowaba_settings nofilter}{* HTML of HelperForm, its values are already escaped *}
</details>

<details id="dowaba-advanced">
    <summary>{l s='Advanced: connect by hand' mod='dowaba_ai'}</summary>
    {include file='./configure_header.tpl'}
</details>
{/if}
