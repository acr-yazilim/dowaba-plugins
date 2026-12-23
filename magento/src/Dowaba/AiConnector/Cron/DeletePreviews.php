<?php
/**
 * Dowaba AI Connector — deletes order summaries that nobody confirmed. They contain a name, a phone number and
 * an address, so they must also go away in a shop that gets no more requests.
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Cron;

use Dowaba\AiConnector\Model\OrderPreview;

class DeletePreviews
{
    public function __construct(
        private readonly OrderPreview $orderPreview
    ) {
    }

    public function execute(): void
    {
        $this->orderPreview->purgeExpired();
    }
}
