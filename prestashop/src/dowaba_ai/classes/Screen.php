<?php
/**
 * DoWaba AI for PrestaShop - Screen of the module page, server side
 *
 * The shop owner opens the DoWaba account, tries the assistant and connects WhatsApp and Instagram without
 * leaving the shop. Who does what:
 *   views/js/screen.js        draws the screen in the browser and sends every click to this shop
 *   AdminDowabaAiController   checks who is asking
 *   DowabaScreen (this file)  passes the request on to DoWaba and gives back the parts the browser may see
 *
 * Rules that keep the shop safe:
 *   - The browser can use only the requests and fields in ACTIONS. Who is asking (owner, language, version)
 *     is added here and never taken from the browser.
 *   - The secret of the shop and the key of a trusted browser (manager token) never reach the JavaScript.
 *   - Nothing is sent to DoWaba before the owner clicks "Start".
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaScreen
{
    /** Requests of the browser and the kind of each field, see cleanInput(). "register" is the button "Start". */
    public const ACTIONS = [
        'register' => [],
        'state' => [],
        'start' => ['email' => 'text', 'terms' => 'yes', 'yurtdisi' => 'yes', 'ai_data' => 'yes', 'privacy_notice' => 'yes'],
        'verify' => ['code' => 'digits'],
        'cancel' => [],
        'manager-code' => [],
        'manager-verify' => ['code' => 'digits'],
        'assistant' => ['enabled' => 'yes'],
        'ai-consent' => [],
        'test' => ['message' => 'text', 'conversation_id' => 'id'],
        'channel-link' => ['channel' => 'text', 'documents' => 'hashes'],
        'panel-login' => ['target' => 'text'],
    ];

    /** Requests that open or change the account. DoWaba refuses them too when "owner" is false. */
    public const OWNER_ONLY = ['register', 'start', 'verify', 'cancel'];

    /** Parts of an answer that the browser gets. true = a plain value, "*" = every item of a list. */
    private const PUBLIC_PARTS = self::PUBLIC_STATE + [
        'error' => true,
        'retry_after' => true,
        'state' => self::PUBLIC_STATE,
        'reply' => true,
        'images' => ['*' => true],
        'conversation_id' => true,
        'remaining' => true,
        'url' => true,
    ];

    private const PUBLIC_STATE = [
        'stage' => true,
        'shop' => ['name' => true, 'url' => true],
        'owner' => true,
        'manager' => true,
        'returning' => true,
        'code' => ['email' => true, 'expires_at' => true, 'resend_at' => true],
        'manager_code' => ['email' => true, 'expires_at' => true, 'resend_at' => true],
        'link' => ['url' => true, 'email' => true, 'expires_at' => true],
        'account' => ['kind' => true, 'business' => true, 'email' => true],
        'assistant' => ['enabled' => true, 'needs_consent' => true, 'stopped' => true, 'sample_product' => true],
        'channels' => [
            'whatsapp' => ['connected' => true, 'label' => true],
            'instagram' => ['connected' => true, 'label' => true],
            'documents' => ['*' => ['slug' => true, 'title' => true, 'url' => true, 'sha256' => true]],
        ],
        'credit' => ['currency' => true, 'balance' => true, 'replies' => true, 'low' => true, 'own_key' => true],
        'links' => ['terms' => true, 'transfer' => true, 'privacy' => true, 'panel' => true, 'credit' => true, 'prices' => true, 'support' => true],
    ];

    /** The assistant may think longer than the other requests take. */
    private const TEST_SECONDS = 60;

    /** A browser that typed the code of the account e-mail stays trusted for 180 days. DoWaba checks this too. */
    private const MANAGER_SECONDS = 15552000;

    /** When new shop data could not be sent, the screen tries again after this time and not with every request. */
    private const SYNC_PAUSE_SECONDS = 600;

    /** @var Module */
    private $module;

    /** @var Context */
    private $context;

    public function __construct(Module $module, Context $context)
    {
        $this->module = $module;
        $this->context = $context;
    }

    // ================================================================ module page

    /** Everything views/js/screen.js needs to begin. No secret: the page source is readable in the browser. */
    public function pageData(): array
    {
        $address = $this->context->link->getAdminLink(DowabaMenuEntry::CLASS_NAME) . '&ajax=1&action=screen';
        $shop = $this->shop();

        return [
            // Without the domain: the back office can be open under another one than the shop settings say.
            'endpoint' => preg_replace('#^https?://[^/]+#', '', $address),
            'locale' => $this->context->language->language_code,
            'registered' => (bool) DowabaRegistration::current(),
            'owner' => $this->isOwner(),
            'test_shop' => defined('DOWABA_AI_SERVER'),
            'email' => $this->context->employee->email,
            'shop' => [$shop['name'], DowabaStoreUrl::base(), $shop['country'] . ', ' . $shop['currency'], $shop['sample_product'] ?? ''],
            'problem' => $this->addressProblem(),
            'old_address' => DowabaRegistration::otherAddress(),
            'closed' => !Configuration::get('PS_SHOP_ENABLE'),
            'fallback' => 'dowaba-advanced',
            'bar' => '.page-head',
            'links' => [
                'prices' => $this->pricesUrl(),
                'panel' => DowabaClient::SERVER . '/admin',
                'support' => DowabaClient::SERVER . '/destek',
            ],
            'texts' => DowabaScreenTexts::all($this->module),
        ];
    }

    /** Pages of dowaba.com exist in these languages. All others read English. */
    public function pricesUrl(): string
    {
        $iso = $this->context->language->iso_code;

        return DowabaClient::SERVER . '/fiyatlandirma?lang=' . (in_array($iso, ['tr', 'en', 'de', 'fr', 'it', 'ru', 'ar'], true) ? $iso : 'en');
    }

    // ================================================================ requests of the browser

    /**
     * @param array $input Fields from the browser
     *
     * @return array Answer for the browser: the new state, or ['error' => code]
     */
    public function handle(string $action, array $input): array
    {
        if (!isset(self::ACTIONS[$action])) {
            return ['error' => 'unavailable'];
        }
        if (in_array($action, self::OWNER_ONLY, true) && !$this->isOwner()) {
            return ['error' => 'owner_required'];
        }
        if ('register' === $action) {
            $answer = $this->register();
        } elseif ('state' === $action) {
            $answer = $this->state();
        } else {
            $answer = $this->ask($action, self::cleanInput($action, $input), 'test' === $action ? self::TEST_SECONDS : 20);
        }

        return self::pick($answer, self::PUBLIC_PARTS);
    }

    /**
     * Button "Start": makes a secret, a key for the assistant, and registers the shop. DoWaba calls
     * controllers/front/proof.php before it answers.
     */
    private function register(): array
    {
        if ($this->addressProblem()) {
            return ['error' => 'https_required'];
        }

        return $this->alone(function (): array {
            $shop = $this->shopData();
            $key = DowabaAuth::newKey();
            $before = (string) Configuration::get(DowabaRegistration::SETTING);
            $install = '';
            try {
                $answer = DowabaClient::post('register', [
                    'platform' => 'prestashop',
                    'base_url' => DowabaStoreUrl::base(),
                    'secret' => DowabaRegistration::begin(),
                    'api_key' => $key,
                ] + $shop + $this->commonFields());
                if (!isset($answer['error']) && is_scalar($answer['install'] ?? null) && preg_match('/^[\x21-\x7E]{1,200}$/D', (string) $answer['install'])) {
                    $install = (string) $answer['install'];
                }
            } finally {
                if ('' === $install) { // refused, or an error in the shop: everything stays as it was
                    Configuration::updateValue(DowabaRegistration::SETTING, $before);
                }
            }
            if ('' === $install) {
                return ['error' => $answer['error'] ?? 'unavailable'];
            }
            DowabaRegistration::finish($install, $this->fingerprint());
            DowabaAuth::prepareKey($key);
            DowabaAuth::useNextKey();
            Configuration::updateValue('DOWABA_AI_STATUS', 1);
            Configuration::updateValue('DOWABA_AI_SCOPE_READ', 1);

            return $this->ask('state');
        });
    }

    /** DoWaba keeps a copy of the function list. After an update of the module it gets the new one first. */
    private function state(): array
    {
        if ($this->mustSync()) {
            $answer = $this->alone(function (): array {
                if (!$this->mustSync()) {
                    return $this->ask('state'); // another tab was faster
                }
                DowabaRegistration::update(['sync_after' => time() + self::SYNC_PAUSE_SECONDS]);
                $shop = $this->shopData();
                $before = (string) Configuration::get('DOWABA_AI_API_KEY_NEXT');
                $answer = $this->ask('sync', ['api_key' => DowabaAuth::prepareKey(DowabaAuth::newKey())] + $shop);
                if (!isset($answer['error'])) {
                    DowabaAuth::useNextKey();
                    DowabaRegistration::update(['sent' => $this->fingerprint()]);
                } elseif (!in_array($answer['error'], ['unavailable', 'unknown_install'], true)) {
                    Configuration::updateValue('DOWABA_AI_API_KEY_NEXT', $before); // refused, so DoWaba did not keep the new key
                }

                return $answer;
            });
            if (!isset($answer['error'])) {
                return $answer;
            }
        }

        return $this->ask('state');
    }

    private function mustSync(): bool
    {
        $registration = DowabaRegistration::current();

        return $registration && $registration['sent'] !== $this->fingerprint() && ($registration['sync_after'] ?? 0) <= time();
    }

    /** Sends one request in the name of this shop. */
    private function ask(string $action, array $fields = [], int $seconds = 20): array
    {
        $registration = DowabaRegistration::current();
        if (!$registration) {
            return ['error' => 'unknown_install'];
        }
        $cookie = self::cookieName($registration['install'], $this->context->employee ? (int) $this->context->employee->id : 0);
        $token = $_COOKIE[$cookie] ?? '';
        $answer = DowabaClient::post($action, $fields + $this->commonFields() + (self::isToken($token) ? ['manager_token' => $token] : []), $registration, $seconds);

        if (isset($answer['error'])) {
            if ('unknown_install' === $answer['error']) {
                $this->forget($registration['install']);
            }

            return $answer;
        }
        if (self::isToken($answer['manager_token'] ?? '')) {
            // By hand and not with setcookie(): PHP 7.1 and 7.2 cannot write SameSite.
            header('Set-Cookie: ' . self::cookie($cookie, $answer['manager_token'], __PS_BASE_URI__ . basename(_PS_ADMIN_DIR_) . '/', $this->isSecure()), false);
        }

        return $answer;
    }

    /** Ends a registration that DoWaba does not know any more, unless the shop has registered again meanwhile. */
    private function forget(string $install): void
    {
        Configuration::loadConfiguration();
        if ((DowabaRegistration::current()['install'] ?? '') === $install) {
            DowabaRegistration::forget();
            DowabaAuth::removeKeys();
        }
    }

    /** Tells DoWaba that the module is being removed. Without an answer the shop goes on after 8 seconds. */
    public function disconnect(): void
    {
        try {
            $registration = DowabaRegistration::current();
            if ($registration) {
                // PrestaShop has already checked that this person may remove the module. On the command line there is no employee.
                DowabaClient::post('disconnect', ['owner' => true] + $this->commonFields(), $registration, 8);
            }
        } catch (Throwable $e) {
            DowabaAuditLogger::shopError('disconnect', $e);
        }
    }

    // ================================================================ data for DoWaba

    private function commonFields(): array
    {
        return [
            'locale' => $this->context->language->iso_code,
            'owner' => $this->isOwner(),
            'module_version' => $this->module->version,
            'platform_version' => _PS_VERSION_,
        ];
    }

    private function shopData(): array
    {
        return ['manifest' => DowabaManifest::build($this->module->version), 'shop' => $this->shop()];
    }

    private function shop(): array
    {
        // The customers read the language of the shop, not the one of the employee.
        $visitor = $this->context->cloneContext();
        $visitor->language = new Language((int) Configuration::get('PS_LANG_DEFAULT'));
        $product = Tools::substr(trim((new DowabaProductReader($visitor))->sampleName()), 0, 80);

        return [
            'name' => (string) Configuration::get('PS_SHOP_NAME'),
            'country' => (string) Country::getIsoById((int) Configuration::get('PS_COUNTRY_DEFAULT')),
            'currency' => (string) (new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT')))->iso_code,
        ] + ('' === $product ? [] : ['sample_product' => $product]);
    }

    private function fingerprint(): string
    {
        return hash('sha256', (string) json_encode($this->shopData(), JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    /** Only the main administrator of the shop ("SuperAdmin") may open or change the account. */
    public function isOwner(): bool
    {
        return $this->context->employee && $this->context->employee->isSuperAdmin();
    }

    private function addressProblem(): string
    {
        if ($this->hasManyShops()) {
            return 'multistore';
        }

        return defined('DOWABA_AI_SERVER') ? '' : DowabaStoreUrl::problem(); // the test shops have a local address
    }

    /** Settings saved for "all shops" would open every shop with the key of this one, so one must be chosen first. */
    public function hasManyShops(): bool
    {
        return Shop::isFeatureActive() && Shop::CONTEXT_SHOP !== Shop::getContext();
    }

    /** The cookie of a trusted browser travels only over https. The local test shops have no https. */
    private function isSecure(): bool
    {
        return !defined('DOWABA_AI_SERVER') || Tools::usingSecureMode();
    }

    /**
     * Two registrations at the same time would mix up their keys, so the second one is refused.
     *
     * @param callable $work Returns an array
     */
    public function alone(callable $work): array
    {
        $lock = "'dowaba" . md5(_DB_NAME_ . _DB_PREFIX_) . "'";
        if (!Db::getInstance()->getValue('SELECT GET_LOCK(' . $lock . ', 0)', false)) {
            return ['error' => 'busy'];
        }
        try {
            Configuration::loadConfiguration(); // the request before this one may have changed the settings

            return $work();
        } finally {
            Db::getInstance()->getValue('SELECT RELEASE_LOCK(' . $lock . ')', false);
        }
    }

    // ================================================================ filters

    /** Keeps the fields of this request, each in the right form. A wrong field is left out. */
    public static function cleanInput(string $action, array $input): array
    {
        $clean = [];
        foreach (self::ACTIONS[$action] as $name => $kind) {
            $value = $input[$name] ?? null;
            if ('yes' === $kind) {
                $clean[$name] = true === $value;
            } elseif ('text' === $kind && is_string($value)) {
                $clean[$name] = Tools::substr(trim($value), 0, 2000);
            } elseif ('id' === $kind && is_string($value) && preg_match('/^[A-Za-z0-9-]{8,64}$/D', $value)) {
                $clean[$name] = $value;
            } elseif ('digits' === $kind && is_string($value)) {
                $clean[$name] = Tools::substr(preg_replace('/\D/', '', $value), 0, 12);
            } elseif ('hashes' === $kind) {
                $clean[$name] = [];
                foreach (is_array($value) ? $value : [] as $slug => $hash) {
                    if (preg_match('/^[\w-]{1,100}$/D', (string) $slug) && is_string($hash) && preg_match('/^[0-9a-f]{64}$/D', $hash)) {
                        $clean[$name][$slug] = $hash;
                    }
                }
            }
        }

        return $clean;
    }

    /**
     * Keeps only the parts of an answer that $allowed names.
     *
     * @param mixed $value
     * @param array|true $allowed
     *
     * @return mixed
     */
    public static function pick($value, $allowed)
    {
        if (true === $allowed) {
            return is_scalar($value) ? $value : null;
        }
        if (!is_array($value)) {
            return null;
        }
        $result = [];
        if (isset($allowed['*'])) {
            foreach ($value as $item) {
                $result[] = self::pick($item, $allowed['*']);
            }

            return $result;
        }
        foreach (array_intersect_key($allowed, $value) as $name => $part) {
            $result[$name] = self::pick($value[$name], $part);
        }

        return $result;
    }

    // ================================================================ cookie of a trusted browser

    /** One cookie for each registration and employee: people who share a computer do not share their rights. */
    public static function cookieName(string $install, int $idEmployee): string
    {
        return 'dowaba_ai_' . substr(hash('sha256', $install . ' ' . $idEmployee), 0, 12);
    }

    /** @param mixed $token */
    private static function isToken($token): bool
    {
        return is_string($token) && 1 === preg_match('/^[\w.~|=+\/-]{16,500}$/D', $token);
    }

    public static function cookie(string $name, string $token, string $path, bool $secure): string
    {
        return $name . '=' . rawurlencode($token) . '; Max-Age=' . self::MANAGER_SECONDS . '; Path=' . $path
            . '; HttpOnly; SameSite=Strict' . ($secure ? '; Secure' : '');
    }
}
