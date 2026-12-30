<?php

// Router for `php -S`: returns the request exactly as it arrived, so the test can check what cURL really sent.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

header('Content-Type: application/json');
echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'uri' => $_SERVER['REQUEST_URI'],
    'headers' => array_change_key_case(getallheaders()),
    'body' => (string) file_get_contents('php://input'),
]);
