<?php
/**
 * DoWaba AI for PrestaShop - Order summaries waiting for confirmation
 *
 * An order needs two calls: psm_order_preview shows the summary, psm_order_confirm creates the order
 * after the customer says yes. This class remembers the summary between the two calls.
 *
 * States of a row:
 *   open       the customer has not answered yet (5 minutes)
 *   processing one request is creating the order now (at most 10 minutes)
 *   done       the order exists; the row keeps only its number, no personal data
 *
 * The step from open to processing is one UPDATE, so two confirmations at the same moment can never
 * create two orders. A repeated confirmation (e.g. after a network timeout) gets the same order back.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaOrderPreview
{
    public const TTL_SECONDS = 300;

    /**
     * Longest time one request may need to create an order. Mail servers of shops can be very slow.
     * Until then a repeated confirmation hears "in progress" and never starts a second order.
     */
    public const PROCESSING_TTL_SECONDS = 600;

    /** How long a finished preview can still answer "this order already exists". */
    public const DONE_TTL_SECONDS = 86400;

    /**
     * @return string New preview id
     */
    public static function store(array $payload): string
    {
        self::purgeExpired();
        $id = 'prv_' . bin2hex(random_bytes(12));
        // Plain ASCII JSON: older shops use a 3-byte connection charset that rejects emoji.
        $saved = Db::getInstance()->execute(
            'INSERT INTO ' . self::table() . " (preview_id, payload, state, expires_at) VALUES ('" . pSQL($id) . "', '"
            . pSQL(json_encode($payload), true) . "', 'open', DATE_ADD(NOW(), INTERVAL " . self::TTL_SECONDS . ' SECOND))'
        );
        if (!$saved) {
            throw new RuntimeException('Preview could not be saved');
        }

        return $id;
    }

    /**
     * Takes the preview for this request.
     *
     * @return array|null Payload, or null when it is expired, unknown or already taken
     */
    public static function claim(string $id): ?array
    {
        $db = Db::getInstance();
        $db->execute(
            'UPDATE ' . self::table() . " SET state = 'processing', expires_at = DATE_ADD(NOW(), INTERVAL " . self::PROCESSING_TTL_SECONDS . " SECOND)
             WHERE preview_id = '" . pSQL($id) . "' AND state = 'open' AND expires_at > NOW()"
        );
        if (1 !== (int) $db->Affected_Rows()) {
            return null;
        }
        $row = self::row($id);
        $payload = $row ? json_decode($row['payload'], true) : null;

        return is_array($payload) ? $payload : null;
    }

    /** The order exists: keep its number, delete name, phone and address. */
    public static function finish(string $id, int $idOrder): void
    {
        Db::getInstance()->execute(
            'UPDATE ' . self::table() . " SET state = 'done', payload = '', id_order = " . $idOrder . ',
             expires_at = DATE_ADD(NOW(), INTERVAL ' . self::DONE_TTL_SECONDS . " SECOND)
             WHERE preview_id = '" . pSQL($id) . "'"
        );
    }

    public static function discard(string $id): void
    {
        Db::getInstance()->execute('DELETE FROM ' . self::table() . " WHERE preview_id = '" . pSQL($id) . "'");
    }

    /**
     * @return array|null Keys: state, id_order, payload, late (1: the order in progress never reported a result)
     */
    public static function row(string $id): ?array
    {
        $row = Db::getInstance()->getRow(
            'SELECT state, id_order, payload, expires_at <= NOW() AS late FROM ' . self::table() . "
             WHERE preview_id = '" . pSQL($id) . "' AND (expires_at > NOW() OR state = 'processing')",
            false
        );

        return $row ?: null;
    }

    public static function isValidId(string $id): bool
    {
        return 1 === preg_match('/^prv_[a-f0-9]{24}$/', $id);
    }

    /**
     * Summaries hold personal data, so they do not stay after their time is over. A row in progress is
     * left alone, because its request still needs it. Such a row stays only after a crash of the server
     * and is deleted one day later.
     */
    public static function purgeExpired(): void
    {
        Db::getInstance()->execute(
            'DELETE FROM ' . self::table() . " WHERE (state <> 'processing' AND expires_at < NOW())
             OR expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY)"
        );
    }

    private static function table(): string
    {
        return '`' . _DB_PREFIX_ . 'dowaba_preview`';
    }
}
