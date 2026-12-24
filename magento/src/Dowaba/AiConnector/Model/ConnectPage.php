<?php
/**
 * Dowaba AI Connector — the page of DoWaba that connects this store.
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Model;

use Dowaba\AiConnector\Model\Api\ApiException;

class ConnectPage
{
    private const ADDRESS = 'https://dowaba.com/admin/connect';

    public function __construct(private readonly StoreUrl $storeUrl)
    {
    }

    /**
     * The key is in the part after "#". Browsers do not send that part to a server, so it is in no log file.
     *
     * @param string $key Empty = the owner pastes the key on the page
     * @throws ApiException The store has no fixed address
     */
    public function url(string $key = ''): string
    {
        return self::ADDRESS . '?platform=magento&manifest=' . rawurlencode($this->storeUrl->manifest())
            . ($key !== '' ? '#k=' . rawurlencode($key) : '');
    }

    /** Why the button cannot connect this store, and what the owner has to do. Empty = it can. */
    public function problem(): string
    {
        try {
            $manifest = $this->storeUrl->manifest();
        } catch (ApiException $e) {
            return $e->getNote();
        }
        if (!self::isPublic((string) parse_url($manifest, PHP_URL_HOST))) {
            return (string) __('This store has a local address, so DoWaba cannot reach it. Connect it when the store has its public address.');
        }
        if (strtolower((string) parse_url($manifest, PHP_URL_SCHEME)) !== 'https') {
            return (string) __('This store does not use https, so the key would travel without encryption. Install an SSL certificate and enter the https address as Secure Base URL first.');
        }

        return '';
    }

    /** Can this host be reached from the internet? */
    public static function isPublic(string $host): bool
    {
        $host = strtolower(trim($host, '[].'));
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        // The last part of a public name starts with a letter; "127.1" is another way to write 127.0.0.1.
        return preg_match('/\.\p{L}[^.]*$/u', $host)
            && !preg_match('/\.(local|localhost|localdomain|test|internal|intranet|corp|lan|home|home\.arpa|example|invalid)$/', $host);
    }
}
