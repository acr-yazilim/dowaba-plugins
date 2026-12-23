<?php
/**
 * Dowaba AI Connector — order summaries that wait for a yes.
 *
 * An order needs two calls: mgm_order_preview shows the summary, mgm_order_confirm creates the order after the
 * customer says yes. This class remembers the summary between the two calls.
 *
 * States of a row:
 *   open       the customer has not answered yet (5 minutes)
 *   processing one request is creating the order now (at most 10 minutes)
 *   done       the order exists; the row keeps only its number, no personal data
 *
 * The step from open to processing is one UPDATE, so two confirmations at the same moment can never create two
 * orders. The Magento cache cannot promise that; until version 0.1.2 the summary was stored there.
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Model;

use Magento\Framework\App\ResourceConnection;

class OrderPreview
{
    public const TTL_SECONDS = 300;

    /**
     * Longest time one request may need to create an order (slow mail server). Until then a repeated
     * confirmation hears "in progress" and never starts a second order.
     */
    private const PROCESSING_TTL_SECONDS = 600;

    /** How long a finished summary can still answer "this order already exists". */
    private const DONE_TTL_SECONDS = 86400;

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /** Saves the summary and returns its ID: prv_ + 24 hex characters (96 bits). */
    public function store(array $payload): string
    {
        $this->purgeExpired();
        $id = 'prv_' . bin2hex(random_bytes(12));
        $this->resource->getConnection()->insert($this->table(), [
            'preview_id' => $id,
            'payload'    => json_encode($payload, JSON_THROW_ON_ERROR),
            'state'      => 'open',
            'expires_at' => $this->after(self::TTL_SECONDS),
        ]);

        return $id;
    }

    /** Takes the summary for this request. Null: expired, unknown or already taken. */
    public function claim(string $id): ?array
    {
        $taken = $this->resource->getConnection()->update(
            $this->table(),
            ['state' => 'processing', 'expires_at' => $this->after(self::PROCESSING_TTL_SECONDS)],
            ['preview_id = ?' => $id, 'state = ?' => 'open', 'expires_at > NOW()']
        );

        return $taken === 1 ? $this->find($id)['payload'] : null;
    }

    /** The order exists: keep its number, delete name, phone number and address. */
    public function finish(string $id, int $orderId): void
    {
        $this->resource->getConnection()->update(
            $this->table(),
            ['state' => 'done', 'payload' => json_encode(['order' => $orderId]), 'expires_at' => $this->after(self::DONE_TTL_SECONDS)],
            ['preview_id = ?' => $id]
        );
    }

    public function discard(string $id): void
    {
        $this->resource->getConnection()->delete($this->table(), ['preview_id = ?' => $id]);
    }

    /** @return array|null state, payload, late (the request that creates the order never reported a result) */
    public function find(string $id): ?array
    {
        $connection = $this->resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->table(), ['state', 'payload', 'late' => new \Zend_Db_Expr('expires_at <= NOW()')])
                ->where('preview_id = ?', $id)
                ->where("expires_at > NOW() OR state = 'processing'")
        );

        return $row ? ['state' => $row['state'], 'payload' => json_decode($row['payload'], true), 'late' => (bool) $row['late']] : null;
    }

    public function purgeExpired(): void
    {
        $this->resource->getConnection()->delete(
            $this->table(),
            "(state <> 'processing' AND expires_at < NOW()) OR expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY)"
        );
    }

    public function isValidId(string $id): bool
    {
        return preg_match('/^prv_[a-f0-9]{24}$/D', $id) === 1;
    }

    private function table(): string
    {
        return $this->resource->getTableName('dowaba_ai_preview');
    }

    /** The clock of the database, for writing and for reading. */
    private function after(int $seconds): \Zend_Db_Expr
    {
        return new \Zend_Db_Expr("DATE_ADD(NOW(), INTERVAL $seconds SECOND)");
    }
}
