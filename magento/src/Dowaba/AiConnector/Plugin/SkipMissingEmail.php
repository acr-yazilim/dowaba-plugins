<?php
/**
 * Dowaba AI Connector — no e-mail to customers who gave no address.
 *
 * Magento would send order, invoice and shipment e-mails to the placeholder of MissingEmail. The mail server refuses
 * them or sends an error message to the shop. The copy for the owner of the shop is still sent.
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Plugin;

use Dowaba\AiConnector\Model\MissingEmail;
use Magento\Framework\Mail\EmailMessageInterface;
use Magento\Framework\Mail\TransportInterface;
use Magento\Sales\Model\Order\Email\Container\IdentityInterface;

class SkipMissingEmail
{
    /** A blind copy ("bcc") travels with the e-mail to the customer. Without that e-mail, the owner needs a separate one. */
    public function afterGetCopyMethod(IdentityInterface $subject, mixed $method): mixed
    {
        return MissingEmail::is((string) $subject->getCustomerEmail()) ? 'copy' : $method;
    }

    public function aroundSendMessage(TransportInterface $subject, callable $proceed): void
    {
        $message = $subject->getMessage();
        $recipients = $message instanceof EmailMessageInterface
            ? array_merge($message->getTo() ?: [], $message->getCc() ?: [], $message->getBcc() ?: [])
            : [];
        $real = array_filter($recipients, fn($address): bool => !MissingEmail::is((string) $address->getEmail()));
        if ($real || !$recipients) {
            $proceed();
        }
    }
}
