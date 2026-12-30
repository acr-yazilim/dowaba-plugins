<?php

require_once __DIR__ . '/client.php';
require_once __DIR__ . '/registration.php';
require_once __DIR__ . '/manifest_functions.php';
require_once __DIR__ . '/screen_texts.php';

final class DowabaScreen {
    /** Requests of the browser and the kind of each field, see cleanInput(). "register" is the button "Start". */
    const ACTIONS = [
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
        'credit-catalog' => [],
        'credit-checkout' => ['provider' => 'provider', 'amount_try' => 'amount', 'amount_usd' => 'amount'],
        'credit-status' => ['provider' => 'provider', 'order_id' => 'order'],
    ];

    /** Parts of an answer that the browser gets. true = a plain value, "*" = every item of a list. */
    const ESTIMATOR = [
        'currency' => true, 'min' => true, 'max' => true, 'credit_per_unit' => true,
        'quick_amounts' => ['*' => true],
        'models' => ['*' => ['model' => true, 'label' => true, 'credit_per_reply' => true, 'replies_per_unit' => true]],
    ];

    const PUBLIC_PARTS = self::PUBLIC_STATE + [
        'error' => true,
        'retry_after' => true,
        'state' => self::PUBLIC_STATE,
        'reply' => true,
        'images' => ['*' => true],
        'conversation_id' => true,
        'remaining' => true,
        'url' => true,
        'default_currency' => true,
        'estimators' => ['TRY' => self::ESTIMATOR, 'USD' => self::ESTIMATOR],
        'providers' => ['paytr' => true, 'stripe' => true],
        'provider' => true, 'order_id' => true, 'status' => true,
        'iframe_url' => true, 'checkout_url' => true,
        'amount_try' => true, 'amount_usd' => true, 'credit_usd' => true,
    ];

    const PUBLIC_STATE = [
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

    const COOKIE = 'dowaba_ai_manager';
    const MANAGER_SECONDS = 15552000;

    private $registry;
    private $owner;
    private $saveKey;
    private $locale;

    public function __construct($registry, bool $owner, callable $saveKey) {
        DowabaRegistration::init($registry);
        $this->registry = $registry;
        $this->owner = $owner;
        $this->saveKey = $saveKey;
        $config = $registry->get('config');
        $language = $config->get('config_language_admin') ?: $config->get('config_admin_language');
        $this->locale = strpos((string)$language, 'tr') === 0 ? 'tr' : 'en';
    }

    public function pageData(string $endpoint, bool $publicHost): array {
        $config = $this->registry->get('config');
        $shop = $this->shop();
        $id = (int)$this->registry->get('user')->getId();
        $user = $this->registry->get('db')->query("SELECT email FROM `" . DB_PREFIX . "user` WHERE user_id = $id LIMIT 1")->row;
        $base = DowabaStoreUrl::base($this->registry);
        return [
            'endpoint' => $endpoint,
            'locale' => $this->locale,
            'registered' => (bool)DowabaRegistration::current(),
            'replaces_key' => (bool)$config->get('module_dowaba_ai_api_key_hash'),
            'owner' => $this->owner,
            'email' => (string)($user['email'] ?? ''),
            'shop' => [$shop['name'], $base, implode(', ', array_filter([$shop['country'], $shop['currency']])), $shop['sample_product'] ?? ''],
            'problem' => defined('DOWABA_AI_SERVER') ? '' : (!$publicHost ? 'local' : (stripos($base, 'https://') === 0 ? '' : 'http')),
            'old_address' => DowabaRegistration::otherAddress(),
            'closed' => (bool)$config->get('config_maintenance'),
            'fallback' => 'dowaba-advanced',
            'links' => [
                'prices' => DowabaClient::SERVER . '/fiyatlandirma?lang=' . $this->locale,
                'panel' => DowabaClient::SERVER . '/admin',
                'support' => DowabaClient::SERVER . '/destek',
            ],
            'texts' => DowabaScreenTexts::all($this->registry->get('language')),
        ];
    }

    public static function manifestForScreen($registry): array {
        $manifest = DowabaManifestFunctions::manifest(DowabaStoreUrl::base($registry), $registry->get('config'));
        $manifest['connection']['auth_type'] = 'api_key';
        $manifest['connection']['auth_header'] = 'X-Dowaba-Key';
        return $manifest;
    }

    private function shop(): array {
        $config = $this->registry->get('config');
        $db = $this->registry->get('db');
        $country = $db->query("SELECT iso_code_2 FROM `" . DB_PREFIX . "country` WHERE country_id = " . (int)$config->get('config_country_id') . " LIMIT 1")->row;
        $product = $db->query("SELECT pd.name FROM `" . DB_PREFIX . "product` p
            JOIN `" . DB_PREFIX . "product_to_store` ps ON ps.product_id = p.product_id AND ps.store_id = 0
            JOIN `" . DB_PREFIX . "product_description` pd ON pd.product_id = p.product_id
            JOIN `" . DB_PREFIX . "language` l ON l.language_id = pd.language_id
            WHERE p.status = 1 AND p.date_available <= CURRENT_TIMESTAMP AND l.code = '" . $db->escape((string)$config->get('config_language')) . "'
            ORDER BY p.product_id LIMIT 1")->row;
        $sample = trim(html_entity_decode((string)($product['name'] ?? ''), ENT_QUOTES, 'UTF-8'));
        return [
            'name' => html_entity_decode((string)$config->get('config_name'), ENT_QUOTES, 'UTF-8'),
            'country' => strtoupper((string)($country['iso_code_2'] ?? '')),
            'currency' => strtoupper((string)$config->get('config_currency')),
        ] + ($sample === '' ? [] : ['sample_product' => mb_substr($sample, 0, 80, 'UTF-8')]);
    }

    private function common(): array {
        return [
            'owner' => $this->owner,
            'locale' => $this->locale,
            'module_version' => DowabaManifestFunctions::PLUGIN_VERSION,
            'platform_version' => VERSION,
        ];
    }

    public function handle(string $action, array $input): array {
        if (!isset(self::ACTIONS[$action])) return ['error' => 'unavailable'];
        if (!$this->owner && in_array($action, ['register', 'start', 'verify', 'cancel'], true)) {
            return ['error' => 'owner_required'];
        }
        if ($action === 'register' || $action === 'state') {
            $answer = $this->connect($action);
        } else {
            $fields = self::cleanInput($action, $input);
            if ($action === 'credit-checkout') {
                if (count($fields) !== 2) return ['error' => 'invalid_amount'];
                $ip = $this->registry->get('request')->server['REMOTE_ADDR'] ?? '';
                if (self::publicIp($ip)) $fields['buyer_ip'] = $ip;
            }
            if ($action === 'credit-status' && count($fields) !== 2) return ['error' => 'invalid_order'];
            $answer = $this->ask($action, $fields);
        }
        return self::pick($answer, self::PUBLIC_PARTS);
    }

    /** Reuse the installation's API key on sync. A new registration has a new random secret. */
    private static function apiKey(string $secret): string {
        return 'opc_' . hash_hmac('sha256', 'dowaba-opencart-api', $secret);
    }

    private function connect(string $action): array {
        $registration = DowabaRegistration::current();
        if (!$registration && $action === 'state') return ['error' => 'unknown_install'];
        $base = DowabaStoreUrl::base($this->registry);
        if (!defined('DOWABA_AI_SERVER') && stripos($base, 'https://') !== 0) return ['error' => 'https_required'];
        $data = ['manifest' => self::manifestForScreen($this->registry), 'shop' => $this->shop()];
        $sent = hash('sha256', (string)json_encode($data));
        if ($registration && ($registration['sent'] === $sent || ($registration['sync_after'] ?? 0) > time())) {
            return $this->ask('state');
        }

        // Serialize only registration and sync. The public proof never waits for this lock.
        $db = $this->registry->get('db');
        $lock = 'dowaba_' . substr(hash('sha256', DB_DATABASE . '|' . DB_PREFIX), 0, 32);
        if (empty($db->query("SELECT GET_LOCK('$lock', 0) AS acquired")->row['acquired'])) return ['error' => 'busy'];
        try {
            $before = DowabaRegistration::setting();
            $latest = $db->query("SELECT `value` FROM `" . DB_PREFIX . "setting` WHERE store_id = 0 AND `key` = '" . DowabaRegistration::SETTING . "' LIMIT 1")->row;
            if (($latest['value'] ?? '') !== $before) return ['error' => 'busy'];
            if ($registration) {
                DowabaRegistration::update(['sync_after' => time() + 600]);
                $answer = $this->ask('sync', $data + ['api_key' => self::apiKey($registration['secret'])]);
                if (!isset($answer['error'])) {
                    DowabaRegistration::update(['sent' => $sent, 'sync_after' => 0]);
                    return $answer;
                }
                if (in_array($answer['error'], ['unknown_install', 'not_available'], true)) return $answer;
            } else {
                $secret = DowabaRegistration::begin();
                $key = self::apiKey($secret);
                $answer = DowabaClient::post('register', [
                    'platform' => 'opencart', 'base_url' => $base, 'secret' => $secret, 'api_key' => $key,
                ] + $data + $this->common());
                $install = $answer['install'] ?? null;
                if (!is_scalar($install) || !preg_match('/^[\x21-\x7E]{1,200}$/D', (string)$install)) {
                    DowabaRegistration::restore($before);
                    return ['error' => $answer['error'] ?? 'unavailable'];
                }
                DowabaRegistration::finish((string)$install, $sent);
                call_user_func($this->saveKey, $key, true);
                $this->cookie('');
            }
        } finally {
            $db->query("SELECT RELEASE_LOCK('$lock')");
        }
        return $this->ask('state');
    }

    private function ask(string $action, array $fields = []): array {
        $registration = DowabaRegistration::current();
        if (!$registration) return ['error' => 'unknown_install'];
        $token = $_COOKIE[self::COOKIE] ?? '';
        if (self::isToken($token)) $fields['manager_token'] = $token;
        if (!isset($fields['manager_token']) && in_array($action, ['ai-consent', 'channel-link', 'panel-login', 'credit-catalog', 'credit-checkout', 'credit-status'], true)) {
            return ['error' => 'manager_required'];
        }
        $answer = DowabaClient::post($action, $fields + $this->common(), $registration, $action === 'test' ? 60 : 20);
        if (($answer['error'] ?? '') === 'unknown_install') {
            $this->forget($registration);
        } elseif (self::isToken($answer['manager_token'] ?? null)) {
            $this->cookie($answer['manager_token']);
        }
        return $answer;
    }

    private function forget(array $registration) {
        DowabaRegistration::restore('');
        $this->cookie('');
        if ($registration) call_user_func($this->saveKey, self::apiKey($registration['secret']), false);
    }

    public function disconnect() {
        $registration = DowabaRegistration::current();
        try {
            if ($registration) DowabaClient::post('disconnect', $this->common(), $registration, 4);
        } catch (\Throwable $e) {
            // Local removal must also work when the server cannot be reached.
        }
        $this->forget($registration);
    }

    private static function isToken($value): bool {
        return is_string($value) && preg_match('~^[a-zA-Z0-9_.|=+/\x7e-]{16,500}$~D', $value);
    }

    private function cookie(string $token) {
        $server = $this->registry->get('request')->server;
        $path = rtrim(dirname($server['SCRIPT_NAME'] ?? '/index.php'), '/') . '/';
        if (!preg_match('~^/[a-zA-Z0-9_./%+-]*$~D', $path)) return;
        $age = $token === '' ? 0 : self::MANAGER_SECONDS;
        header('Set-Cookie: ' . self::COOKIE . '=' . rawurlencode($token) . '; Max-Age=' . $age . '; Path=' . $path
            . '; HttpOnly; SameSite=Strict' . (DowabaStoreUrl::secure($server) ? '; Secure' : ''), false);
        if ($token === '') unset($_COOKIE[self::COOKIE]);
    }

    public static function publicIp($ip): bool {
        if (!is_string($ip) || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
        if (defined('FILTER_FLAG_GLOBAL_RANGE') && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) return false;
        if (strpos($ip, ':') !== false) {
            $hex = bin2hex(inet_pton($ip));
            return preg_match('/^[23]/', $hex) && strpos($hex, '20010db8') !== 0;
        }
        return !preg_match('/^(0\.|100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|192\.0\.[02]\.|198\.(1[89]\.|51\.100\.)|203\.0\.113\.|(22[4-9]|23\d)\.)/', $ip);
    }

    /** Keeps the fields of this request, each in the right form. A wrong field is left out. */
    public static function cleanInput(string $action, array $input): array {
        $clean = [];
        foreach (self::ACTIONS[$action] ?? [] as $name => $kind) {
            $value = $input[$name] ?? null;
            if ($kind === 'provider' && in_array($value, ['paytr', 'stripe'], true)) {
                $clean[$name] = $value;
            } elseif ($kind === 'amount' && isset($clean['provider']) && is_int($value) && $value > 0
                && $name === ($clean['provider'] === 'paytr' ? 'amount_try' : 'amount_usd')) {
                $clean[$name] = $value;
            } elseif ($kind === 'order' && isset($clean['provider']) && (is_string($value) || is_int($value)) && preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', (string)$value)) {
                $clean[$name] = (string)$value;
            } elseif ('yes' === $kind) {
                $clean[$name] = true === $value;
            } elseif ('text' === $kind && is_string($value)) {
                $clean[$name] = mb_substr(trim($value), 0, 2000);
            } elseif ('id' === $kind && is_string($value) && preg_match('/^[A-Za-z0-9-]{8,64}$/D', $value)) {
                $clean[$name] = $value;
            } elseif ('digits' === $kind && is_string($value)) {
                $clean[$name] = mb_substr(preg_replace('/\D/', '', $value), 0, 12);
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
    public static function pick($value, $allowed) {
        if (true === $allowed) {
            return is_scalar($value) ? $value : null;
        }
        if (!is_array($value)) {
            return null;
        }
        $result = [];
        if (isset($allowed['*'])) {
            foreach ($value as $index => $item) {
                if (!is_int($index)) continue;
                $result[] = self::pick($item, $allowed['*']);
            }

            return $result;
        }
        foreach (array_intersect_key($allowed, $value) as $name => $part) {
            $result[$name] = self::pick($value[$name], $part);
        }

        return $result;
    }
}
