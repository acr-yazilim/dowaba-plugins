<?php
/**
 * DoWaba AI for PrestaShop - Entry "DoWaba AI" in the menu of the back office
 *
 * A click on the menu opens the module page. The same address answers the requests of the screen
 * (views/js/screen.js) with JSON: &ajax=1&action=screen. PrestaShop checks the token of the address, this
 * file checks the rights of the employee, DowabaScreen does the work. Only JSON is accepted: a browser does
 * not let a foreign website send that.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminDowabaAiController extends ModuleAdminController
{
    public function postProcess()
    {
        if (!$this->ajax) {
            $page = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => 'dowaba_ai']);
            if (false === strpos($page, 'dowaba_ai')) {
                $page .= '&configure=dowaba_ai'; // PrestaShop 1.7.0 ignores the last parameter
            }
            Tools::redirectAdmin($page);
        }

        return parent::postProcess();
    }

    /** Body of the request: {"action": "verify", "fields": {"code": "123456"}} */
    public function ajaxProcessScreen()
    {
        ob_start(); // a PHP notice of another module must not break the JSON

        $module = $this->module;
        $isJson = 0 === stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');
        if (!$module instanceof Dowaba_Ai || !$isJson || !$this->access('edit') || !$module->getPermission('configure')) {
            DowabaJson::send(200, ['error' => 'forbidden']);

            return;
        }
        $body = json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true);
        $action = is_string($body['action'] ?? null) ? $body['action'] : '';
        $fields = is_array($body['fields'] ?? null) ? $body['fields'] : [];

        // A test question takes up to a minute. The employee can use other pages of the back office meanwhile.
        if (PHP_SESSION_ACTIVE === session_status()) {
            session_write_close();
        }
        @set_time_limit(90);

        try {
            $answer = $module->screen()->handle($action, $fields);
        } catch (Throwable $e) {
            DowabaAuditLogger::shopError('screen', $e);
            $answer = ['error' => 'unavailable'];
        }
        // Status 200 also for an error: some servers replace the text of an error answer with their own page.
        DowabaJson::send(200, $answer);
    }
}
