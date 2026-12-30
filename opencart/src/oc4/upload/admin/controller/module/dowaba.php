<?php
namespace Opencart\Admin\Controller\Extension\DowabaAi\Module;

use Opencart\System\Library\Extension\DowabaAi\Screen;
use Opencart\System\Library\Extension\DowabaAi\StoreUrl;
use Opencart\System\Library\Extension\DowabaAi\ManifestFunctions;

/**
 * DoWaba AI
 * Route ve izin adı: extension/dowaba_ai/module/dowaba
 */
class Dowaba extends \Opencart\System\Engine\Controller {

    private const ROUTE = 'extension/dowaba_ai/module/dowaba';

    /** Bağlama sayfası. Anahtar adresin # bölümünde gider: tarayıcı o bölümü sunucuya göndermez, günlüğe düşmez. */
    private const CONNECT_PAGE = 'https://dowaba.com/admin/connect';

    /**
     * DoWaba'nın mağazaya bağlandığı adresler (23.12.2026'da ölçüldü). Yalnız uyarı metninde kullanılır;
     * istekleri bu liste engellemez. Adres değişirse yalnız burası ve OC3 kopyası değişir.
     */
    private const DOWABA_IPS = ['116.202.235.124', '2a01:4f8:2b02:2d5::2'];

    /** Ayarlar oc_setting tablosunda `module_dowaba_ai_<anahtar>` adıyla durur. */
    private string $settingPrefix = 'module_dowaba_ai_';

    private array $defaults = [
        'status'               => 0,   // modül kapalıyken API her isteğe 503 döner
        'api_key_hash'         => '',  // sha256(anahtar); anahtarın kendisi saklanmaz
        'api_key_prefix'       => '',  // ilk 12 karakter, yalnız ekranda göstermek için
        'api_key_last_used'    => '',  // DoWaba'nın son geçerli isteği
        'ip_whitelist'         => '',  // virgüllü liste; boş = kısıtlama yok
        'scope_read'           => 1,   // ürün, stok, kategori, sipariş, müşteri okuma
        'scope_write'          => 0,   // sipariş oluşturma: mağaza sahibi açana kadar kapalı
        'audit_retention_days' => 30,
    ];

    public function index(): void {
        $this->load->language(self::ROUTE);
        $this->document->setTitle($this->language->get('heading_title'));

        $warning = '';

        if ($this->request->server['REQUEST_METHOD'] === 'POST') {
            $warning = $this->validateForm();

            if ($warning === '') {
                $this->saveForm();
                $this->session->data['success'] = $this->language->get('text_success');
                $this->response->redirect($this->url->link(self::ROUTE, 'user_token=' . $this->session->data['user_token'], true));
                return;
            }
        } elseif (!$this->canModify()) {
            $warning = $this->language->get('error_permission');
        }

        try {
            $this->load->model(self::ROUTE);
            $this->model_extension_dowaba_ai_module_dowaba->createTables();
        } catch (\Throwable $e) {
            $this->log->write('DoWaba AI: tables could not be created: ' . $e->getMessage());
        }

        // Yönetim adresinde oturum belirteci vardır; ekrandan açılan DoWaba sayfasına gönderilmez.
        $this->response->addHeader('Referrer-Policy: same-origin');
        $this->response->setOutput($this->load->view(self::ROUTE, $this->viewData($warning)));
    }

    /** Modül listesindeki "+" düğmesi: tablolar, izin ve sol menü bağlantısı. */
    public function install(): void {
        if (!$this->canInstall()) return;

        $this->load->model(self::ROUTE);
        $this->model_extension_dowaba_ai_module_dowaba->install();
    }

    public function uninstall(): void {
        if (!$this->canInstall()) return;

        $this->storeScreen()->disconnect();
        $this->load->model(self::ROUTE);
        $this->model_extension_dowaba_ai_module_dowaba->uninstall();
    }

    private function storeScreen() {
        return new Screen($this->registry, $this->canModify(), function ($key, $enable) {
            if ($enable) {
                $this->storeKey($key, true);
                return;
            }
            $settings = $this->settings();
            if (hash_equals((string)$settings[$this->settingPrefix . 'api_key_hash'], hash('sha256', $key))) {
                foreach (['api_key_hash', 'api_key_prefix', 'api_key_last_used'] as $field) {
                    $settings[$this->settingPrefix . $field] = '';
                }
                $this->model_setting_setting->editSetting('module_dowaba_ai', $settings);
            }
        });
    }

    private function screenAccess(): bool {
        $token = $this->session->data['user_token'] ?? '';
        $received = $this->request->get['user_token'] ?? '';
        return $token !== '' && is_string($received) && hash_equals($token, $received)
            && $this->user->hasPermission('access', self::ROUTE);
    }

    public function screen() {
        $server = $this->request->server;
        if (!$this->screenAccess() || ($server['REQUEST_METHOD'] ?? '') !== 'POST'
            || !preg_match('~^application/json(?:\s*;|$)~i', $server['CONTENT_TYPE'] ?? '')) {
            $this->json(['error' => 'forbidden']);
            return;
        }
        $raw = (string)file_get_contents('php://input', false, null, 0, 16385);
        $body = strlen($raw) <= 16384 ? json_decode($raw, true) : null;
        if (!is_string($body['action'] ?? null) || !is_array($body['fields'] ?? [])) {
            $this->json(['error' => 'unavailable']);
            return;
        }
        try {
            $this->json($this->storeScreen()->handle($body['action'], $body['fields'] ?? []));
        } catch (\Throwable $e) {
            $this->json(['error' => 'unavailable']);
        }
    }

    public function asset() {
        $file = $this->text($this->request->get, 'file');
        $types = ['screen.css' => 'text/css', 'screen.js' => 'application/javascript'];
        if (!$this->screenAccess() || !isset($types[$file])) {
            http_response_code(404);
            $this->response->addHeader('HTTP/1.1 404 Not Found');
            $this->json(['error' => 'forbidden']);
            return;
        }
        $this->response->addHeader('X-Content-Type-Options: nosniff');
        $this->response->addHeader('Content-Type: ' . $types[$file] . '; charset=utf-8');
        $this->response->addHeader('Cache-Control: private, max-age=3600');
        $this->response->setOutput(file_get_contents(DIR_EXTENSION . 'dowaba_ai/admin/view/template/module/' . $file));
    }

    /** Olay (admin/view/common/column_left/before): sol menüye "DoWaba AI" bağlantısı ekler. */
    public function menu(string &$route, array &$data): void {
        if (!$this->user->hasPermission('access', self::ROUTE) || !isset($data['menus']) || !isset($this->session->data['user_token'])) {
            return;
        }

        // 0.2.22 ve öncesi bağlantıyı OCMOD ile ekliyordu; o değişiklik önbellekte duruyorsa ikinci satır eklenmez.
        if (in_array('dwb-menu-dowaba-ai', array_column($data['menus'], 'id'), true)) {
            return;
        }

        $data['menus'][] = [
            'id'       => 'menu-dowaba-ai',
            'icon'     => 'fa-solid fa-comments',
            'name'     => 'DoWaba AI',
            'href'     => $this->url->link(self::ROUTE, 'user_token=' . $this->session->data['user_token']),
            'children' => [],
        ];
    }

    /**
     * Ana düğme (AJAX, POST): yeni anahtar üretir, modülü açar ve bağlama adresini döner.
     * Sipariş oluşturma iznine dokunmaz: kapalıysa kapalı kalır.
     */
    public function connect(): void {
        if (!$this->guardPost()) return;

        $key = $this->createKey(true);

        // Eski sürümden yükselten mağazada install() yeniden çalışmaz; menü bağlantısı burada tamamlanır.
        $this->load->model(self::ROUTE);
        $this->model_extension_dowaba_ai_module_dowaba->addMenuLink();

        $this->json([
            'success'     => true,
            'connect_url' => $this->connectPageUrl() . '#k=' . rawurlencode($key),
            'prefix'      => substr($key, 0, 12),
        ]);
    }

    /** Elle bağlama (AJAX, POST): anahtar üretir ve bir kez gösterir. Modülün açık/kapalı durumunu değiştirmez. */
    public function regenerateKey(): void {
        if (!$this->guardPost()) return;

        $key = $this->createKey(false);

        $this->json([
            'success'   => true,
            'plain_key' => $key,
            'prefix'    => substr($key, 0, 12),
        ]);
    }

    /**
     * "Bağlantıyı denetle" (AJAX): DoWaba'nın mağazaya ulaşmasını engelleyebilecek her şeyi sırayla arar ve
     * ilk engeli, ne yapılacağını söyleyerek döner.
     */
    public function testConnection(): void {
        $this->load->language(self::ROUTE);

        if (!$this->user->hasPermission('access', self::ROUTE)) {
            $this->json(['success' => false, 'error' => $this->language->get('error_permission')]);
            return;
        }

        $url = $this->manifestUrl();

        if (!$this->config->get($this->settingPrefix . 'status')) {
            $this->json(['success' => false, 'code' => 'disabled', 'error' => $this->language->get('error_check_disabled')]);
            return;
        }
        if ((string)$this->config->get($this->settingPrefix . 'api_key_hash') === '') {
            $this->json(['success' => false, 'code' => 'no_key', 'error' => $this->language->get('error_check_no_key')]);
            return;
        }

        [$status, $body, $error] = $this->fetch($url);
        $manifest = json_decode($body, true);

        if ($error !== '') {
            $this->json(['success' => false, 'code' => 'unreachable', 'error' => sprintf($this->language->get('error_check_unreachable'), $url, $error)]);
            return;
        }
        if ($status !== 200) {
            $this->json(['success' => false, 'code' => 'http', 'error' => sprintf($this->language->get('error_check_http'), $url, $status)]);
            return;
        }
        if (!is_array($manifest) || empty($manifest['functions'])) {
            $this->json(['success' => false, 'code' => 'content', 'error' => sprintf($this->language->get('error_check_content'), $url)]);
            return;
        }

        $host = (string)parse_url($url, PHP_URL_HOST);
        if (!self::isPublicHost($host)) {
            $this->json(['success' => false, 'code' => 'local', 'error' => sprintf($this->language->get('error_check_local'), $host)]);
            return;
        }

        $this->json([
            'success'        => true,
            'function_count' => count($manifest['functions']),
            'message'        => sprintf($this->language->get('text_check_ok'), count($manifest['functions'])),
        ]);
    }

    /** İstek kaydı (AJAX): DoWaba'nın son istekleri. */
    public function auditLog(): void {
        $this->load->language(self::ROUTE);

        if (!$this->user->hasPermission('access', self::ROUTE)) {
            $this->json(['success' => false, 'error' => $this->language->get('error_permission')]);
            return;
        }

        $limit = max(10, min(500, (int)($this->text($this->request->get, 'limit') ?: 100)));
        $slug = $this->text($this->request->get, 'function_slug') ?: null;
        $status = (int)$this->text($this->request->get, 'status') ?: null;

        $this->load->model(self::ROUTE);
        $rows = $this->model_extension_dowaba_ai_module_dowaba->getAuditLog($limit, $slug, $status);

        $this->json([
            'success' => true,
            'count'   => count($rows),
            'rows'    => array_map(fn(array $r): array => [
                'function_slug' => $r['function_slug'],
                'request_ip'    => $r['request_ip'],
                'status_code'   => (int)$r['status_code'],
                'duration_ms'   => (int)$r['duration_ms'],
                'error_message' => $r['error_message'],
                'created_at'    => $r['created_at'],
            ], $rows),
        ]);
    }

    /** Adres internetten erişilebilir mi? localhost, .local/.test ve özel IP aralıkları → hayır. */
    public static function isPublicHost(string $host): bool {
        $host = strtolower(trim($host, '[]'));

        if ($host === '') return false;

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool)filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return strpos($host, '.') !== false && !preg_match('/\.(local|localhost|test|internal|lan|example|invalid)$/', $host);
    }

    // ---------------------------------------------------------------- yardımcılar

    /**
     * install() ve uninstall() adresleri tarayıcıdan da açılabilir. OpenCart kurulum ekranı bu metotları çağırırken modülün
     * izni kullanıcının oturumuna henüz yüklenmemiştir; o ekranın kendi izni de yeterlidir.
     */
    private function canInstall(): bool {
        return $this->canModify() || $this->user->hasPermission('modify', 'extension/module');
    }

    private function canModify(): bool {
        return (bool)$this->user->hasPermission('modify', self::ROUTE);
    }

    /** Tek değer beklenen alan; dizi gelirse boş. */
    private function text(array $source, string $key): string {
        $value = $source[$key] ?? '';

        return is_scalar($value) ? trim((string)$value) : '';
    }

    private function json(array $payload): void {
        $this->response->addHeader('Content-Type: application/json');
        $this->response->addHeader('Cache-Control: no-store, private');  // yanıtta yeni anahtar olabilir
        $this->response->setOutput(json_encode($payload));
    }

    /** Ayar değiştiren AJAX uçları: yalnız POST ve yalnız "modify" izni olan yönetici. */
    private function guardPost(): bool {
        $this->load->language(self::ROUTE);

        if (!$this->canModify()) {
            $this->json(['success' => false, 'error' => $this->language->get('error_permission')]);
            return false;
        }
        if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
            $this->json(['success' => false, 'error' => 'POST required']);
            return false;
        }

        return true;
    }

    /** Kayıtlı ayarlar; hiç yazılmamış olanlar varsayılanıyla gelir. */
    private function settings(): array {
        $this->load->model('setting/setting');
        $stored = $this->model_setting_setting->getSetting('module_dowaba_ai');

        foreach ($this->defaults as $key => $default) {
            $stored[$this->settingPrefix . $key] ??= $default;
        }

        return $stored;
    }

    /**
     * Anahtar üretir: opc_ + 64 onaltılık karakter. Veritabanına yalnız sha256 özeti ve ilk 12 karakter yazılır;
     * eski anahtar o anda geçersiz olur. editSetting() gruptaki bütün satırları silip yeniden yazdığı için
     * bütün ayarlar birlikte gönderilir.
     */
    private function createKey(bool $enable): string {
        $key = 'opc_' . bin2hex(random_bytes(32));
        $this->storeKey($key, $enable);
        return $key;
    }

    private function storeKey(string $key, bool $enable) {
        $settings = $this->settings();

        $settings[$this->settingPrefix . 'api_key_hash'] = hash('sha256', $key);
        $settings[$this->settingPrefix . 'api_key_prefix'] = substr($key, 0, 12);
        $settings[$this->settingPrefix . 'api_key_last_used'] = '';

        if ($enable) {
            $settings[$this->settingPrefix . 'status'] = 1;
        }

        $this->model_setting_setting->editSetting('module_dowaba_ai', $settings);
    }

    /** Formda bulunan alanları günceller; anahtar alanları formda yoktur ve korunur. */
    private function saveForm(): void {
        $post = $this->request->post;
        $settings = $this->settings();

        foreach (['status', 'scope_read', 'scope_write'] as $flag) {
            $settings[$this->settingPrefix . $flag] = empty($post[$this->settingPrefix . $flag]) ? 0 : 1;
        }
        // validateForm() hepsinin geçerli olduğunu gördü; IPv6 tek yazımla saklanır (2A01:04F8:0::2 → 2a01:4f8::2).
        $settings[$this->settingPrefix . 'ip_whitelist'] = implode(', ', array_map(function ($ip) {
            return inet_ntop(inet_pton($ip));
        }, $this->ipList($this->text($post, $this->settingPrefix . 'ip_whitelist'))));
        $settings[$this->settingPrefix . 'audit_retention_days'] = max(1, min(365, (int)($this->text($post, $this->settingPrefix . 'audit_retention_days') ?: 30)));

        $this->model_setting_setting->editSetting('module_dowaba_ai', $settings);
    }

    /** @return string Hata metni; sorun yoksa boş. */
    private function validateForm(): string {
        if (!$this->canModify()) {
            return $this->language->get('error_permission');
        }

        foreach ($this->ipList($this->text($this->request->post, $this->settingPrefix . 'ip_whitelist')) as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                return sprintf($this->language->get('error_invalid_ip'), $this->plain($ip));
            }
        }

        return '';
    }

    private function ipList(string $value): array {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn(string $ip): bool => $ip !== ''));
    }

    private function viewData(string $warning): array {
        $token = 'user_token=' . $this->session->data['user_token'];
        $data = [];

        // Kayıtlı ayarlar; hatalı formda kullanıcının yazdığı değerler ekranda kalır.
        foreach ($this->settings() as $key => $value) {
            $data[$key] = isset($this->request->post[$key]) ? $this->plain($this->text($this->request->post, $key)) : $value;
        }

        // url->link() adresi &amp; ile döner. Şablona düz adres verilir; kaçışı şablon yapar.
        $data['action'] = $this->plain($this->url->link(self::ROUTE, $token, true));
        $data['cancel'] = $this->plain($this->url->link('marketplace/extension', $token . '&type=module', true));
        $data['dashboard_url'] = $this->plain($this->url->link('common/dashboard', $token, true));
        foreach (['connect' => 'connect', 'regenerate' => 'regenerateKey', 'test' => 'testConnection', 'audit_log' => 'auditLog'] as $name => $method) {
            $data[$name . '_url'] = $this->plain($this->url->link(self::ROUTE . '.' . $method, $token, true));
        }

        $route = self::ROUTE . '.';
        $host = (string)parse_url(StoreUrl::base($this->registry), PHP_URL_HOST);
        $screen = $this->storeScreen()->pageData('index.php?route=' . $route . 'screen', self::isPublicHost($host));
        $data['screen_config'] = json_encode($screen, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $assets = 'index.php?route=' . $route . 'asset&' . $token . '&v=' . ManifestFunctions::PLUGIN_VERSION;
        $data['screen_css_url'] = $assets . '&file=screen.css';
        $data['screen_js_url'] = $assets . '&file=screen.js';

        $data['manifest_url'] = $this->manifestUrl();
        $data['connect_page_url'] = $this->connectPageUrl();
        $data['connected'] = $data['module_dowaba_ai_status'] && $data['module_dowaba_ai_api_key_hash'] !== '';
        $data['last_request'] = $data['module_dowaba_ai_api_key_last_used']
            ? sprintf($this->language->get('text_last_request'), $data['module_dowaba_ai_api_key_last_used'])
            : $this->language->get('text_no_request');
        unset($data['module_dowaba_ai_api_key_hash']);

        $data['help_ip_whitelist'] = sprintf($this->language->get('help_ip_whitelist'), implode(', ', self::DOWABA_IPS));
        $ips = $this->ipList((string)$data['module_dowaba_ai_ip_whitelist']);
        $data['warning_ip'] = $ips && !array_intersect($ips, self::DOWABA_IPS) ? $this->language->get('warning_ip_whitelist') : '';

        $data['error_warning'] = $warning;
        $data['success'] = $this->session->data['success'] ?? '';
        unset($this->session->data['success']);

        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        return $data;
    }

    private function plain(string $value): string {
        return html_entity_decode($value, ENT_QUOTES, 'UTF-8');
    }

    private function connectPageUrl(): string {
        return self::CONNECT_PAGE . '?platform=opencart&manifest=' . rawurlencode($this->manifestUrl());
    }

    /** Mağazanın bağlantı bilgisini veren herkese açık adres. */
    private function manifestUrl(): string {
        return StoreUrl::base($this->registry) . '/index.php?route=extension/dowaba_ai/manifest';
    }

    /** @return array{0:int,1:string,2:string} [HTTP kodu, gövde, bağlantı hatası] */
    private function fetch(string $url): array {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $result = [(int)curl_getinfo($ch, CURLINFO_HTTP_CODE), is_string($body) ? $body : '', curl_error($ch)];
        curl_close($ch);

        return $result;
    }
}
