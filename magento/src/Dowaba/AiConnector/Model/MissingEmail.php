<?php
/**
 * Dowaba AI Connector — placeholder for the e-mail address of a customer who gave none.
 *
 * Magento cannot save an order without an e-mail address. Nobody can guess the placeholder, and no mail server
 * delivers to it: names that end with .invalid never exist (RFC 2606).
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Model;

class MissingEmail
{
    private const DOMAIN = '@no-email.invalid';

    /** Version 0.1.1 wrote this address into all orders without an e-mail address. */
    private const OLD_ADDRESS = 'guest@dowaba.local';

    public static function create(): string
    {
        return 'chat-' . bin2hex(random_bytes(6)) . self::DOMAIN;
    }

    public static function is(string $email): bool
    {
        $email = strtolower($email);

        return str_ends_with($email, self::DOMAIN) || $email === self::OLD_ADDRESS;
    }
}
