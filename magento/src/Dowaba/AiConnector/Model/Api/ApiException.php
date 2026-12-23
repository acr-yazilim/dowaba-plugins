<?php
/**
 * Dowaba AI Connector — an answer that ends the request: HTTP status, error code and advice for the assistant.
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Model\Api;

class ApiException extends \RuntimeException
{
    /**
     * @param int $status HTTP status
     * @param string $error Short code, for example "total_changed". It is written to the audit log.
     * @param string $note What the assistant or the owner of the shop does now
     * @param array $details More fields of the answer
     */
    public function __construct(int $status, string $error, private readonly string $note = '', private readonly array $details = [])
    {
        parent::__construct($error, $status);
    }

    public function getPayload(): array
    {
        return ['error' => $this->getMessage()] + $this->details + ($this->note !== '' ? ['note' => $this->note] : []);
    }

    public function getNote(): string
    {
        return $this->note;
    }

    public function getDetails(): array
    {
        return $this->details;
    }
}
