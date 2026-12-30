<?php
/**
 * DoWaba AI for PrestaShop - Module main class
 *
 * Connects the shop to DoWaba. The assistant of DoWaba answers customers on WhatsApp and Instagram
 * and reads products, stock and orders from this shop. The storefront does not change.
 *
 * Where to find what:
 *   views/js/screen.js, classes/Screen.php  the screen of the module page: account, test chat, channels, credit
 *   views/templates/admin/                  the module page
 *   controllers/front/api.php               answers the calls of the assistant
 *   controllers/front/manifest.php          tells DoWaba which functions exist
 *   classes/                                catalog, orders, API key, database tables
 *   translations/                           made from i18n/*.json, see build.sh in the repository
 *
 * This file must stay readable for PHP 5.6, so that old servers get a clear message in install(). Constants
 * with "public" are not, that is why they are in the classes.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 *
 * @see      https://dowaba.com
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

if (PHP_VERSION_ID >= 70100) {
    foreach (['ApiException', 'Json', 'Phone', 'StoreUrl', 'Schema', 'Auth', 'ScopeGuard', 'AuditLogger', 'ProductReader', 'OrderReader', 'OrderPreview', 'OrderBuilder', 'Manifest', 'Registration', 'Client', 'Screen', 'ScreenTexts', 'MenuEntry'] as $dowabaClass) {
        require_once dirname(__FILE__) . '/classes/' . $dowabaClass . '.php';
    }
    unset($dowabaClass);
}

class Dowaba_Ai extends Module
{
    public function __construct()
    {
        $this->name = 'dowaba_ai';
        $this->tab = 'social_networks';
        $this->version = '0.3.0';
        $this->author = 'ACR Yapay Zeka (DoWaba)';
        $this->need_instance = 0;
        // Plain strings on purpose: the validator of PrestaShop reads them without running the code.
        $this->ps_versions_compliancy = ['min' => '1.7.0', 'max' => '9.2.99'];
        $this->bootstrap = true;
        // Product key of the PrestaShop Marketplace. Needed for update messages.
        $this->module_key = '499fd42d03a2e28e29d5bf5067c38f71';

        parent::__construct();

        $this->displayName = $this->l('DoWaba AI: chatbot for WhatsApp and Instagram');
        $this->description = $this->l('AI assistant that answers your customers on WhatsApp and Instagram with live products, stock and order status from your shop. It can also take orders in the chat.');
        $this->confirmUninstall = $this->l('Uninstall DoWaba AI? The assistant can no longer read your shop. Your products and orders stay.');

        if (!Configuration::get('DOWABA_AI_API_KEY_HASH')) {
            $this->warning = $this->l('Not connected yet. Click Configure: it takes a few minutes.');
        }
    }

    public function install()
    {
        if (PHP_VERSION_ID < 70100) {
            $this->_errors[] = $this->l('DoWaba AI needs PHP 7.1 or newer. Ask your hosting company to update PHP.');

            return false;
        }
        if (Shop::isFeatureActive()) {
            Shop::setContext(Shop::CONTEXT_ALL);
        }
        if (!parent::install() || !DowabaSchema::install() || !DowabaMenuEntry::install()) {
            return false;
        }
        foreach (DowabaSchema::SETTINGS as $name => $value) {
            Configuration::updateValue($name, $value);
        }

        return true;
    }

    public function uninstall()
    {
        $this->screen()->disconnect();
        foreach (array_keys(DowabaSchema::SETTINGS) as $name) {
            Configuration::deleteByName($name);
        }

        return DowabaMenuEntry::uninstall() && DowabaSchema::uninstall() && parent::uninstall();
    }

    /**
     * @return DowabaScreen
     */
    public function screen()
    {
        return new DowabaScreen($this, $this->context);
    }

    // ================================================================ module page

    /**
     * Page behind the "Configure" button: the screen, or the three steps by hand for a shop that was connected
     * that way. The steps are also under "Advanced" of the screen.
     *
     * A key opens the orders of the shop, so the steps and the settings are only for the main administrator.
     */
    public function getContent()
    {
        $message = '';
        $newKey = '';
        $wasConnected = (bool) Configuration::get('DOWABA_AI_API_KEY_HASH');
        $isOwner = $this->screen()->isOwner();
        $texts = DowabaScreenTexts::all($this);
        if ($isOwner && 'POST' === $_SERVER['REQUEST_METHOD']) {
            if ($this->screen()->hasManyShops()) {
                $message = $this->displayError($texts['problem_multistore']);
            } elseif (Tools::isSubmit('submitDowabaConnect')) {
                $newKey = $this->connect();
                $message = $newKey ? '' : $this->displayError($texts['errors']['busy']);
            } elseif (Tools::isSubmit('submitDowabaSettings')) {
                $message = $this->saveSettings();
            }
        }

        $this->assignConnectPanel($newKey, $wasConnected);
        $byHand = Configuration::get('DOWABA_AI_API_KEY_HASH') && !DowabaRegistration::exists();
        if ($byHand && !$isOwner) {
            return $this->displayWarning($texts['owner_only']);
        }
        if ($byHand && !Tools::getValue('dowaba_screen')) {
            return $message . $this->display(__FILE__, 'views/templates/admin/configure_header.tpl') . $this->renderSettings();
        }

        // The version in the address makes browsers load the new files after an update.
        $files = $this->_path . 'views/';
        $this->context->controller->addJS($files . 'js/screen.js?v=' . $this->version);
        $this->context->controller->addCSS($files . 'css/screen.css?v=' . $this->version, 'all', null, false);
        $this->context->smarty->assign([
            'dowaba_screen' => json_encode($this->screen()->pageData()),
            'dowaba_settings_open' => Tools::isSubmit('submitDowabaSettings'),
        ]);

        $page = $message . $this->display(__FILE__, 'views/templates/admin/screen.tpl');
        if (!$isOwner) {
            return $page;
        }

        return $page . $this->display(__FILE__, 'views/templates/admin/settings_start.tpl')
            . $this->renderSettings()
            . $this->display(__FILE__, 'views/templates/admin/settings_end.tpl');
    }

    /**
     * Connection by hand, one click: switches the connection on and creates the key.
     *
     * @return string The new key, shown once: the shop keeps only its hash. Empty when the screen is busy.
     */
    private function connect()
    {
        $result = $this->screen()->alone(function () {
            // The new key replaces the one that the screen gave to DoWaba, so that registration ends here.
            $this->screen()->disconnect();
            DowabaRegistration::forget();

            Configuration::updateValue('DOWABA_AI_STATUS', 1);
            Configuration::updateValue('DOWABA_AI_SCOPE_READ', 1);
            Configuration::updateValue('DOWABA_AI_CONNECTED_REVISION', DowabaManifest::REVISION);

            return ['key' => DowabaAuth::generateKey()];
        });

        return isset($result['key']) ? $result['key'] : '';
    }

    /**
     * @return string HTML message
     */
    private function saveSettings()
    {
        $errors = [];
        foreach (['DOWABA_AI_STATUS', 'DOWABA_AI_SCOPE_READ', 'DOWABA_AI_SCOPE_WRITE'] as $name) {
            Configuration::updateValue($name, (int) (bool) Tools::getValue($name));
        }
        $days = (int) Tools::getValue('DOWABA_AI_AUDIT_RETENTION_DAYS');
        Configuration::updateValue('DOWABA_AI_AUDIT_RETENTION_DAYS', max(1, min(365, $days)));

        $ips = DowabaAuth::parseIps((string) Tools::getValue('DOWABA_AI_IP_WHITELIST'));
        if ($ips['invalid']) {
            $errors[] = $this->l('This is not an IP address:') . ' ' . Tools::safeOutput(implode(', ', $ips['invalid']));
        } else {
            Configuration::updateValue('DOWABA_AI_IP_WHITELIST', implode(', ', $ips['valid']));
        }

        $address = DowabaStoreUrl::cleanOverride((string) Tools::getValue('DOWABA_AI_MANIFEST_BASE_URL'));
        if (null === $address) {
            $errors[] = $this->l('The public shop address must look like https://www.example.com');
        } else {
            Configuration::updateValue('DOWABA_AI_MANIFEST_BASE_URL', $address);
        }

        return $errors ? $this->displayError(implode('<br>', $errors)) : $this->displayConfirmation($this->l('Settings saved.'));
    }

    /**
     * Values for configure_header.tpl.
     *
     * @param string $newKey Key created by this request, or empty
     * @param bool $wasConnected True when an older key existed before this request
     */
    private function assignConnectPanel($newKey, $wasConnected)
    {
        $manifestUrl = DowabaStoreUrl::manifest();
        $lastUsed = (string) Configuration::get('DOWABA_AI_API_KEY_LAST_USED');
        $hasKey = (bool) Configuration::get('DOWABA_AI_API_KEY_HASH');

        if ($newKey) {
            $state = 'finish';
        } elseif (!$hasKey) {
            $state = 'new';
        } elseif (DowabaRegistration::exists()) {
            $state = 'screen';
        } elseif ((int) Configuration::get('DOWABA_AI_CONNECTED_REVISION') !== DowabaManifest::REVISION) {
            $state = 'update';
        } else {
            $state = $lastUsed ? 'connected' : 'waiting';
        }

        // The key travels behind "#". Browsers never send that part to a server, so it is in no log.
        $connectUrl = DowabaClient::SERVER . '/admin/connect?platform=prestashop&manifest=' . rawurlencode($manifestUrl) . '#k=' . rawurlencode($newKey);

        $this->context->smarty->assign([
            'dowaba_state' => $state,
            'dowaba_action' => $this->pageUrl(),
            // src tells DoWaba that this account comes from the PrestaShop module.
            'dowaba_signup_url' => DowabaClient::SERVER . '/admin/login?signup=1&src=prestashop',
            'dowaba_price_url' => $this->screen()->pricesUrl(),
            'dowaba_connect_url' => $newKey ? $connectUrl : '',
            'dowaba_new_key' => $newKey,
            'dowaba_was_connected' => $wasConnected,
            'dowaba_key_prefix' => (string) Configuration::get('DOWABA_AI_API_KEY_PREFIX'),
            'dowaba_manifest_url' => $manifestUrl,
            'dowaba_last_used' => $lastUsed ? Tools::displayDate($lastUsed, true) : '',
            'dowaba_warnings' => $this->connectionProblems(),
        ]);
    }

    /**
     * Reasons why DoWaba could not reach this shop.
     *
     * @return string[] Codes, the texts are in configure_header.tpl
     */
    private function connectionProblems()
    {
        $problems = array_filter([DowabaStoreUrl::problem()]);
        if (!Configuration::get('PS_SHOP_ENABLE')) {
            $problems[] = 'maintenance';
        }

        return $problems;
    }

    private function pageUrl()
    {
        return AdminController::$currentIndex . '&configure=' . $this->name . '&token=' . Tools::getAdminTokenLite('AdminModules');
    }

    private function renderSettings()
    {
        $form = [
            'form' => [
                'legend' => ['title' => $this->l('Settings'), 'icon' => 'icon-cog'],
                'input' => [
                    $this->yesNo('DOWABA_AI_STATUS', $this->l('Connection on'), $this->l('Off: the assistant gets no answer from this shop.')),
                    $this->yesNo('DOWABA_AI_SCOPE_READ', $this->l('Read products and orders'), $this->l('Order data is given only to the person who placed the order.')),
                    $this->yesNo('DOWABA_AI_SCOPE_WRITE', $this->l('Take orders in the chat'), $this->l('The customer sees the total with shipping and must say yes. Works with cash on delivery, bank transfer and check. For card payment the assistant sends the product link.')),
                    [
                        'type' => 'text', 'name' => 'DOWABA_AI_MANIFEST_BASE_URL',
                        'label' => $this->l('Public shop address (optional)'),
                        'desc' => $this->l('Only when customers use another address than the one set in PrestaShop, for example behind a proxy.'),
                    ],
                    [
                        'type' => 'text', 'name' => 'DOWABA_AI_IP_WHITELIST',
                        'label' => $this->l('Allowed IP addresses (optional)'),
                        'desc' => $this->l('Leave empty if you are not sure. The API key already protects the connection. DoWaba calls from:') . ' ' . implode(', ', DowabaAuth::DOWABA_IPS),
                    ],
                    [
                        'type' => 'text', 'name' => 'DOWABA_AI_AUDIT_RETENTION_DAYS', 'class' => 'fixed-width-sm',
                        'label' => $this->l('Keep the request log (days)'),
                    ],
                ],
                'submit' => ['title' => $this->l('Save')],
            ],
        ];

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->submit_action = 'submitDowabaSettings';
        $helper->default_form_language = (int) $this->context->language->id;
        foreach ($form['form']['input'] as $input) {
            $helper->fields_value[$input['name']] = Tools::getValue($input['name'], Configuration::get($input['name']));
        }

        return $helper->generateForm([$form]);
    }

    private function yesNo($name, $label, $description)
    {
        return [
            'type' => 'switch', 'name' => $name, 'label' => $label, 'desc' => $description, 'is_bool' => true,
            'values' => [
                ['id' => $name . '_on', 'value' => 1, 'label' => $this->l('Yes')],
                ['id' => $name . '_off', 'value' => 0, 'label' => $this->l('No')],
            ],
        ];
    }
}
