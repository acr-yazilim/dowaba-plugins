<?php
require_once DIR_SYSTEM . 'library/dowaba_ai/registration.php';

class ControllerExtensionDowabaAiProof extends Controller {
    public function index() {
        $body = ($this->request->server['REQUEST_METHOD'] ?? '') === 'POST'
            ? json_decode((string)file_get_contents('php://input', false, null, 0, 1000), true) : [];
        DowabaRegistration::init($this->registry);
        $proof = DowabaRegistration::proof($body['nonce'] ?? null);
        $status = $proof === null ? 404 : 200;
        $line = $status === 404 ? 'HTTP/1.1 404 Not Found' : 'HTTP/1.1 200 OK';
        http_response_code($status);
        if (!headers_sent()) header($line, true, $status);
        $this->response->addHeader($line);
        $this->response->addHeader('Content-Type: application/json; charset=utf-8');
        $this->response->addHeader('Cache-Control: no-store');
        $this->response->setOutput(json_encode($proof === null ? ['error' => 'no_registration'] : ['proof' => $proof]));
    }
}
