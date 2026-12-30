<?php
require_once DIR_SYSTEM . 'library/dowaba_ai/store_url.php';
require_once DIR_SYSTEM . 'library/dowaba_ai/manifest_functions.php';

/**
 * DoWaba bağlantı dosyası (manifest): mağazanın adresi ve DoWaba'nın çağırabileceği fonksiyonlar.
 *
 * Route: extension/dowaba_ai/manifest
 * Herkese açıktır ve sır içermez; her fonksiyon çağrısı ayrıca anahtarla korunur (auth.php).
 */
class ControllerExtensionDowabaAiManifest extends Controller {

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
        return DowabaManifestFunctions::manifest(DowabaStoreUrl::base($this->registry, true), $this->config, 'opencart3');
    }
}
