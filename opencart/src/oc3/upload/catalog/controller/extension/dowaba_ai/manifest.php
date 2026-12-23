<?php
require_once DIR_SYSTEM . 'library/dowaba_ai/manifest_functions.php';

/**
 * DoWaba bağlantı dosyası (manifest): mağazanın adresi ve DoWaba'nın çağırabileceği fonksiyonlar.
 *
 * Route: extension/dowaba_ai/manifest
 * Herkese açıktır ve sır içermez; her fonksiyon çağrısı ayrıca anahtarla korunur (auth.php).
 */
class ControllerExtensionDowabaAiManifest extends Controller {

    /** Eklenti sürümü. Elle değiştirme: build.sh src/oc4/install.json'daki sürümle eşitler. */
    const PLUGIN_VERSION = '0.2.24';

    public function index() {
        $this->response->addHeader('Content-Type: application/json; charset=utf-8');
        $this->response->addHeader('Access-Control-Allow-Origin: *');
        $this->response->addHeader('Cache-Control: no-store');

        try {
            $output = json_encode($this->manifest(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR);
        } catch (\Throwable $e) {
            $this->log->write('DoWaba AI: manifest failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine());
            http_response_code(500);
            $output = '{"error":"internal_error"}';
        }
        $this->response->setOutput($output);
    }

    private function manifest() {
        $base = $this->resolveBaseUrl();
        $storeName = html_entity_decode((string)($this->config->get('config_name') ?: 'OpenCart'), ENT_QUOTES, 'UTF-8');

        return [
            'schema_version' => '1.0',
            'name'           => 'OpenCart 3 — ' . $storeName,
            'plugin_version' => self::PLUGIN_VERSION,
            'platform'       => 'opencart3',
            'connection'     => [
                'type'          => 'http_api',
                // DoWaba adresteki sorgu bölümünü kendi şablonuyla değiştirir; route bu yüzden query_template içindedir.
                'base_url'      => $base . '/index.php',
                'auth_type'     => 'bearer',
                'allowed_hosts' => array_values(array_filter([parse_url($base, PHP_URL_HOST)])),
            ],
            'functions'      => DowabaManifestFunctions::all(strpos((string)$this->config->get('config_language'), 'tr') === 0),
        ];
    }

    /**
     * Mağazanın adresi: yöneticinin yazdığı adres, yoksa OpenCart'ın kendi ayarı. İstekteki Host başlıkları OKUNMAZ;
     * onları isteği gönderen yazar ve müşteri verisi yanlış bir sunucuya gidebilirdi.
     */
    private function resolveBaseUrl() {
        $override = rtrim(trim((string)$this->config->get('module_dowaba_ai_manifest_base_url')), '/');
        if (preg_match('#^https?://[^/?\#]+[^?\#]*$#i', $override)) {
            return $override;
        }

        // OpenCart açılışta HTTPS_SERVER ve HTTP_SERVER'ı (çoklu mağazada o mağazanın kayıtlı adreslerini) bu ayarlara yazar.
        $base = rtrim((string)$this->config->get('config_ssl'), '/');
        if (stripos($base, 'https://') !== 0) {
            $base = rtrim((string)$this->config->get('config_url'), '/');
        }

        // Yalnız http → https: Cloudflare gibi bir vekil https'i mağazaya http ile iletir ve ayarda http kalır. DoWaba
        // yönlendirmeyi izlemediği için https adresi gerekir. Alan adı burada da istekten alınmaz.
        $server = $this->request->server;
        $https = (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off') || strtolower((string)($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        if ($https && stripos($base, 'http://') === 0) {
            $base = 'https://' . substr($base, 7);
        }

        return $base;
    }
}
