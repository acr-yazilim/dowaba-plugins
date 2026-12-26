<?php
/**
 * DoWaba AI for PrestaShop - Proof of the shop address
 *
 * While the shop registers (button "Start" on the module page), DoWaba calls this address with a random
 * text. The answer is right only when the shop that registers and the shop at this address are the same one.
 *   POST /index.php?fc=module&module=dowaba_ai&controller=proof   {"nonce": "..."}
 * At any other time the answer is an error, see DowabaRegistration::proof().
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'dowaba_ai/dowaba_ai.php';

class Dowaba_AiProofModuleFrontController extends ModuleFrontController
{
    public $auth = false;

    /** Shops with SSL answer on https. "false" would redirect https requests to http. */
    public $ssl = true;

    public function initContent()
    {
        ob_start(); // a PHP notice of another module must not break the JSON

        $body = json_decode((string) file_get_contents('php://input', false, null, 0, 1000), true);
        $proof = DowabaRegistration::proof($body['nonce'] ?? null);
        if (null === $proof) {
            DowabaJson::send(404, ['error' => 'no_registration']);
        }
        DowabaJson::send(200, ['proof' => $proof]);
    }

    /** A new shop is often still closed. The owner can register it all the same. */
    protected function displayMaintenancePage()
    {
    }
}
