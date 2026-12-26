{*
 * DoWaba AI for PrestaShop - Connection by hand, in three steps
 *
 * The whole module page of a shop that was connected this way. For all others it is under "Advanced" of
 * screen.tpl.
 *
 * $dowaba_state tells what the shop owner has to do next:
 *   new        nothing done yet
 *   finish     key created by this request, one click on DoWaba is left
 *   waiting    key exists, DoWaba has not called yet
 *   connected  DoWaba has called
 *   update     connected with an older version, connect once more to get the new functions
 *   screen     connected with the screen, see screen.tpl
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 *}

{if in_array('local', $dowaba_warnings)}
    <div class="alert alert-danger">{l s='DoWaba cannot reach this shop, because the address below works only on your own network. Use the module on the live shop.' mod='dowaba_ai'}
        <br><code>{$dowaba_manifest_url|escape:'html':'UTF-8'}</code></div>
{/if}
{if in_array('http', $dowaba_warnings)}
    <div class="alert alert-warning">{l s='The shop address has no SSL (https). Switch on SSL in Shop Parameters > General before you connect, so that the API key is sent encrypted.' mod='dowaba_ai'}</div>
{/if}
{if in_array('maintenance', $dowaba_warnings)}
    <div class="alert alert-warning">{l s='The shop is in maintenance mode. The assistant gets no answers until you enable the shop.' mod='dowaba_ai'}</div>
{/if}

<div class="panel" id="dowaba-connect">
    <div class="panel-heading"><i class="icon-comments"></i> {l s='Connect your shop to DoWaba' mod='dowaba_ai'}</div>

    {if $dowaba_state == 'finish'}
        <div class="alert alert-success">
            <p><strong>{l s='One click left.' mod='dowaba_ai'}</strong>
                {l s='DoWaba opens in a new tab. Choose your site there and click the connect button. Address and key are already filled in.' mod='dowaba_ai'}</p>
            {if $dowaba_was_connected}
                <p><strong>{l s='You connected this shop before: choose the same site and tick Replace existing connection.' mod='dowaba_ai'}</strong></p>
            {/if}
            <p style="margin:12px 0;">
                <a id="dowaba-finish" href="{$dowaba_connect_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-lg">
                    <i class="icon-external-link"></i> {l s='Finish on DoWaba' mod='dowaba_ai'}</a>
            </p>
            {if !$dowaba_was_connected}
                <p>{l s='You have no account yet? Create it first with the link in step 1 below, then come back to this page and click the green button.' mod='dowaba_ai'}</p>
            {/if}
        </div>
    {elseif $dowaba_state == 'connected'}
        <div class="alert alert-success">
            <strong>{l s='Connected.' mod='dowaba_ai'}</strong>
            {l s='Last request from DoWaba:' mod='dowaba_ai'} {$dowaba_last_used|escape:'html':'UTF-8'}
        </div>
    {elseif $dowaba_state == 'waiting'}
        <div class="alert alert-info">{l s='The key is created, but DoWaba has not asked this shop for anything yet. If you did not finish the connection, click the button in step 2 again.' mod='dowaba_ai'}
            <br><a id="dowaba-new-screen" href="{$dowaba_action|escape:'html':'UTF-8'}&amp;dowaba_screen=1">{l s='Or set everything up on this page, without going to DoWaba.' mod='dowaba_ai'}</a></div>
    {elseif $dowaba_state == 'update'}
        <div class="alert alert-warning">
            <strong>{l s='The module was updated. Please connect once more.' mod='dowaba_ai'}</strong>
            {l s='Your assistant then learns the new functions: variants, categories, orders with your real shipping prices.' mod='dowaba_ai'}
        </div>
    {/if}

    {* The numbers are text: the PrestaShop 9 theme hides the numbers of a list. *}
    <div style="line-height:1.9;padding-left:4px;">
        <div>
            <strong>1. {l s='Create your DoWaba account' mod='dowaba_ai'}</strong><br>
            {l s='The assistant runs on dowaba.com. An account is free and needs no card. After the sign-up, create a site there: it is the place of your shop in DoWaba.' mod='dowaba_ai'}<br>
            <a href="{$dowaba_signup_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer" class="btn btn-default">
                <i class="icon-user"></i> {l s='Create a free account' mod='dowaba_ai'}</a>
        </div>
        <div style="margin-top:12px;">
            <strong>2. {l s='Connect this shop' mod='dowaba_ai'}</strong><br>
            {l s='The module creates an API key and opens DoWaba with everything filled in.' mod='dowaba_ai'}<br>
            <form action="{$dowaba_action|escape:'html':'UTF-8'}" method="post" style="display:inline;">
                <button type="submit" name="submitDowabaConnect" value="1" id="dowaba-connect-button"
                        class="btn {if $dowaba_state == 'finish' || $dowaba_state == 'connected'}btn-default{else}btn-primary btn-lg{/if}"
                        {if in_array($dowaba_state, ['connected', 'update', 'screen'])}onclick="return confirm('{l s='A new key replaces the old one. The assistant stops reading this shop until you finish the connection on DoWaba. Continue?' mod='dowaba_ai' js=1}');"{/if}>
                    <i class="icon-link"></i>
                    {if $dowaba_state == 'new'}{l s='Connect to DoWaba' mod='dowaba_ai'}{else}{l s='Connect again' mod='dowaba_ai'}{/if}
                </button>
            </form>
        </div>
        <div style="margin-top:12px;">
            <strong>3. {l s='Connect WhatsApp or Instagram' mod='dowaba_ai'}</strong><br>
            {l s='In the DoWaba panel open your site and choose the channel. Then ask your assistant for a product of your shop.' mod='dowaba_ai'}
        </div>
    </div>

    <p class="help-block">
        {l s='This module has no monthly fee. Only the AI answers cost money: you load credit on DoWaba and pay per answer, without a subscription, or you use your own Gemini or OpenAI key.' mod='dowaba_ai'}
        <a href="{$dowaba_price_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">{l s='See the prices' mod='dowaba_ai'}</a>
    </p>
</div>

<div class="panel" id="dowaba-manual">
    <div class="panel-heading"><i class="icon-wrench"></i> {l s='Manual connection' mod='dowaba_ai'}</div>
    <p>{l s='Only if the button does not work: open Connect store in the DoWaba panel and paste these two values.' mod='dowaba_ai'}</p>
    <label for="dowaba-manifest-url">{l s='Manifest URL' mod='dowaba_ai'}</label>
    <input id="dowaba-manifest-url" type="text" readonly class="form-control" value="{$dowaba_manifest_url|escape:'html':'UTF-8'}">
    <label for="dowaba-key" style="margin-top:10px;">{l s='API key' mod='dowaba_ai'}</label>
    {if $dowaba_new_key}
        <input id="dowaba-key" type="text" readonly class="form-control" value="{$dowaba_new_key|escape:'html':'UTF-8'}">
        <p class="help-block">{l s='The key is shown only now. Do not send it to anybody.' mod='dowaba_ai'}</p>
    {elseif $dowaba_key_prefix}
        <input id="dowaba-key" type="text" readonly class="form-control" value="{$dowaba_key_prefix|escape:'html':'UTF-8'}…">
        <p class="help-block">{l s='The shop stores no readable copy of the key. Click Connect again to create a new one.' mod='dowaba_ai'}</p>
    {else}
        <input id="dowaba-key" type="text" readonly class="form-control" value="{l s='Click Connect to DoWaba to create it.' mod='dowaba_ai'}">
    {/if}
</div>
