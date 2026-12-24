<?php
/**
 * DoWaba AI for PrestaShop - Module main class
 *
 * Connects the shop to DoWaba. The assistant of DoWaba answers customers on WhatsApp and Instagram
 * and reads products, stock and orders from this shop. The storefront does not change.
 *
 * Where to find what:
 *   controllers/front/manifest.php  tells DoWaba which functions exist
 *   controllers/front/api.php       answers the calls of the assistant
 *   classes/                        catalog, orders, API key, database tables
 *   translations/                   made from i18n/*.json, see build.sh in the repository
 *
 * This file must stay readable for PHP 5.6, so that old servers get a clear message in install().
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
    foreach (['ApiException', 'Phone', 'StoreUrl', 'Schema', 'Auth', 'ScopeGuard', 'AuditLogger', 'ProductReader', 'OrderReader', 'OrderPreview', 'OrderBuilder'] as $dowabaClass) {
        require_once dirname(__FILE__) . '/classes/' . $dowabaClass . '.php';
    }
    unset($dowabaClass);
}

class Dowaba_Ai extends Module
{
    public const DOWABA_URL = 'https://dowaba.com';

    /**
     * Raise this number when controllers/front/manifest.php changes. DoWaba keeps a copy of the
     * manifest, so the module page then asks the shop owner to connect once more.
     */
    public const MANIFEST_REVISION = 2;

    /** Settings and their values after the installation. */
    public const SETTINGS = [
        'DOWABA_AI_STATUS' => 0,
        'DOWABA_AI_SCOPE_READ' => 1,
        'DOWABA_AI_SCOPE_WRITE' => 0,
        'DOWABA_AI_AUDIT_RETENTION_DAYS' => 30,
        'DOWABA_AI_IP_WHITELIST' => '',
        'DOWABA_AI_MANIFEST_BASE_URL' => '',
        'DOWABA_AI_API_KEY_HASH' => '',
        'DOWABA_AI_API_KEY_PREFIX' => '',
        'DOWABA_AI_API_KEY_LAST_USED' => '',
        'DOWABA_AI_CONNECTED_REVISION' => 0,
    ];

    public function __construct()
    {
        $this->name = 'dowaba_ai';
        $this->tab = 'social_networks';
        $this->version = '0.2.13';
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
        if (!parent::install() || !DowabaSchema::install()) {
            return false;
        }
        foreach (self::SETTINGS as $name => $value) {
            Configuration::updateValue($name, $value);
        }

        return true;
    }

    public function uninstall()
    {
        foreach (array_keys(self::SETTINGS) as $name) {
            Configuration::deleteByName($name);
        }

        return DowabaSchema::uninstall() && parent::uninstall();
    }

    // ================================================================ module page

    /**
     * Page behind the "Configure" button.
     */
    public function getContent()
    {
        $message = '';
        $newKey = '';
        $wasConnected = (bool) Configuration::get('DOWABA_AI_API_KEY_HASH');
        if (Tools::isSubmit('submitDowabaConnect')) {
            $newKey = $this->connect();
        } elseif (Tools::isSubmit('submitDowabaSettings')) {
            $message = $this->saveSettings();
        }

        return $message . $this->renderConnectPanel($newKey, $wasConnected) . $this->renderSettings();
    }

    /**
     * One click: switches the connection on and creates the key.
     *
     * @return string The new key. It is shown once, the shop keeps only its hash.
     */
    private function connect()
    {
        Configuration::updateValue('DOWABA_AI_STATUS', 1);
        Configuration::updateValue('DOWABA_AI_SCOPE_READ', 1);
        Configuration::updateValue('DOWABA_AI_CONNECTED_REVISION', self::MANIFEST_REVISION);

        return DowabaAuth::generateKey();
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
     * @param string $newKey Key created by this request, or empty
     * @param bool $wasConnected True when an older key existed before this request
     */
    private function renderConnectPanel($newKey, $wasConnected)
    {
        $manifestUrl = DowabaStoreUrl::manifest();
        $lastUsed = (string) Configuration::get('DOWABA_AI_API_KEY_LAST_USED');
        $hasKey = (bool) Configuration::get('DOWABA_AI_API_KEY_HASH');

        if ($newKey) {
            $state = 'finish';
        } elseif (!$hasKey) {
            $state = 'new';
        } elseif ((int) Configuration::get('DOWABA_AI_CONNECTED_REVISION') !== self::MANIFEST_REVISION) {
            $state = 'update';
        } else {
            $state = $lastUsed ? 'connected' : 'waiting';
        }

        // The key travels behind "#". Browsers never send that part to a server, so it is in no log.
        $connectUrl = self::DOWABA_URL . '/admin/connect?platform=prestashop&manifest=' . rawurlencode($manifestUrl) . '#k=' . rawurlencode($newKey);

        $this->context->smarty->assign([
            'dowaba_state' => $state,
            'dowaba_action' => $this->pageUrl(),
            // src tells DoWaba that this account comes from the PrestaShop module.
            'dowaba_signup_url' => self::DOWABA_URL . '/admin/login?signup=1&src=prestashop',
            'dowaba_price_url' => self::DOWABA_URL . '/fiyatlandirma?lang=' . $this->dowabaLanguage(),
            'dowaba_connect_url' => $newKey ? $connectUrl : '',
            'dowaba_new_key' => $newKey,
            'dowaba_was_connected' => $wasConnected,
            'dowaba_key_prefix' => (string) Configuration::get('DOWABA_AI_API_KEY_PREFIX'),
            'dowaba_manifest_url' => $manifestUrl,
            'dowaba_last_used' => $lastUsed ? Tools::displayDate($lastUsed, true) : '',
            'dowaba_warnings' => $this->connectionProblems($manifestUrl),
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configure_header.tpl');
    }

    /**
     * Reasons why DoWaba could not reach this shop.
     *
     * @return string[] Codes, the texts are in configure_header.tpl
     */
    private function connectionProblems($manifestUrl)
    {
        $problems = [];
        if (!DowabaStoreUrl::isPublic($manifestUrl)) {
            $problems[] = 'local';
        } elseif (0 !== strpos($manifestUrl, 'https://')) {
            $problems[] = 'http';
        }
        if (!Configuration::get('PS_SHOP_ENABLE')) {
            $problems[] = 'maintenance';
        }

        return $problems;
    }

    /** Pages of dowaba.com exist in these languages. All others read English. */
    private function dowabaLanguage()
    {
        $iso = $this->context->language->iso_code;

        return in_array($iso, ['tr', 'en', 'de', 'fr', 'it', 'ru', 'ar'], true) ? $iso : 'en';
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
