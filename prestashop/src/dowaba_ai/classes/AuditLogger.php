<?php
/**
 * DoWaba AI for PrestaShop - Request log
 *
 * Writes one line per request: function, IP, result and time. No customer data, no message text.
 * Old lines are deleted after the number of days set on the module page.
 *
 * The address of the API is public, so anybody can call it. Requests without a valid key therefore get
 * only a few lines a minute. Otherwise a stranger could fill the database of the shop.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaAuditLogger
{
    /** Name of all requests that did not pass the key check or asked for an unknown action. */
    public const REFUSED = 'refused';

    public const REFUSED_LINES_PER_MINUTE = 30;

    public static function write(string $function, string $ip, int $status, int $durationMs, ?string $error = null): void
    {
        try {
            if (self::REFUSED === $function && self::refusedInLastMinute() >= self::REFUSED_LINES_PER_MINUTE) {
                return;
            }
            Db::getInstance()->execute(
                'INSERT INTO `' . _DB_PREFIX_ . "dowaba_audit` (function_slug, request_ip, status_code, duration_ms, error_message, created_at) VALUES ('"
                . pSQL(Tools::substr($function, 0, 64)) . "', '" . pSQL(Tools::substr($ip, 0, 45)) . "', " . $status . ', ' . $durationMs . ', '
                . (null === $error ? 'NULL' : "'" . pSQL(Tools::substr($error, 0, 500)) . "'") . ', NOW())'
            );
            // The module needs no cron job: about one request in 200 cleans up.
            if (1 === random_int(1, 200)) {
                self::cleanUp();
            }
        } catch (Throwable $e) {
            // The log must never stop an answer to a customer.
        }
    }

    /**
     * Writes an unexpected error to the log of PrestaShop (Advanced Parameters > Logs): kind of error and
     * place in the code. The message of the error stays out, because it can contain customer data.
     *
     * @param string $where Function that failed
     * @param int $idCart Cart of the order, or 0
     */
    public static function shopError(string $where, Throwable $error, int $idCart = 0): void
    {
        $text = 'DoWaba AI ' . $where . ': ' . get_class($error) . ' (' . basename($error->getFile()) . ':' . $error->getLine() . ')';
        try {
            PrestaShopLogger::addLog($text, 3, null, $idCart ? 'Cart' : null, $idCart ?: null); // writes equal lines only once
        } catch (Throwable $e) {
            // The database can be the reason of the error. The assistant must still get an answer.
        }
    }

    /** Reads only the lines of the last minute, through the index on created_at. */
    private static function refusedInLastMinute(): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . "dowaba_audit` WHERE created_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE) AND function_slug = '" . self::REFUSED . "'",
            false
        );
    }

    public static function cleanUp(): void
    {
        $days = max(1, min(365, (int) Configuration::get('DOWABA_AI_AUDIT_RETENTION_DAYS') ?: 30));
        Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'dowaba_audit` WHERE created_at < DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)');
        DowabaOrderPreview::purgeExpired();
    }
}
