<?php
/**
 * DoWaba AI for PrestaShop - Manifest
 *
 * DoWaba reads this public address once, when the shop is connected by hand. The content is made by
 * DowabaManifest, it contains no secret and no shop data.
 *   /index.php?fc=module&module=dowaba_ai&controller=manifest
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'dowaba_ai/dowaba_ai.php';

class Dowaba_AiManifestModuleFrontController extends ModuleFrontController
{
    public $auth = false;

    /** Shops with SSL answer on https. "false" would redirect https requests to http. */
    public $ssl = true;

    public function initContent()
    {
        ob_start(); // a PHP notice of another module must not break the JSON

        try {
            DowabaJson::send(200, DowabaManifest::build($this->module->version));
        } catch (Throwable $e) {
            DowabaAuditLogger::shopError('manifest', $e);
            DowabaJson::send(500, ['error' => 'shop_error', 'note' => 'The shop could not create the manifest. The shop owner finds the error in Advanced Parameters > Logs.']);
        }
    }
}
