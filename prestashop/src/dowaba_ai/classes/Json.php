<?php
/**
 * DoWaba AI for PrestaShop - JSON answer
 *
 * All addresses of the module that answer with JSON use this function.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaJson
{
    /** Writes the answer and ends the request. Output of other modules is thrown away, it would break the JSON. */
    public static function send(int $status, array $payload): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        ini_set('serialize_precision', '-1'); // 23.33 and not 23.329999999999998
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
    }
}
