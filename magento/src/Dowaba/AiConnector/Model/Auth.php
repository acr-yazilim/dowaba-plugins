<?php
/**
 * Dowaba AI Connector — Bearer Auth + IP whitelist verifier.
 *
 * Validates each inbound request:
 *   - Authorization: Bearer <mgm_xxx>, or X-Dowaba-Key: <mgm_xxx>
 *   - sha256(provided) === stored_hash (constant-time)
 *   - optional IP whitelist
 *   - touches api_key_last_used (silent, direct DB — never breaks the request)
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Model;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;

class Auth
{
    /** Bearer key format: mgm_ + 32..128 hex chars. */
    private const KEY_PATTERN = '/^mgm_[a-f0-9]{32,128}$/i';

    public function __construct(
        private readonly Config $config,
        private readonly RemoteAddress $remoteAddress
    ) {
    }

    /**
     * @return array{success: bool, status: int, error: string|null, client_ip: string}
     */
    public function verify(HttpRequest $request): array
    {
        $clientIp = (string) ($this->remoteAddress->getRemoteAddress() ?: '0.0.0.0');

        // 1) Module enabled?
        if (!$this->config->isEnabled()) {
            return $this->fail(503, 'Dowaba AI module is disabled', $clientIp);
        }

        // 2) Key from the request headers
        $providedKey = $this->providedKey($request);
        if ($providedKey === '') {
            return $this->fail(401, 'Bearer token required', $clientIp);
        }

        // 3) Plain key format sanity
        if (!preg_match(self::KEY_PATTERN, $providedKey)) {
            return $this->fail(401, 'Invalid bearer token', $clientIp);
        }

        // 4) Stored hash compare (constant-time)
        $storedHash = $this->config->getApiKeyHash();
        if ($storedHash === '') {
            return $this->fail(503, 'API key not yet generated', $clientIp);
        }
        if (!hash_equals($storedHash, hash('sha256', $providedKey))) {
            return $this->fail(401, 'Invalid bearer token', $clientIp);
        }

        // 5) IP whitelist
        $ipWhitelist = $this->config->getIpWhitelist();
        if ($ipWhitelist !== '') {
            if (!self::isInList($clientIp, $ipWhitelist)) {
                return $this->fail(403, 'IP not whitelisted', $clientIp);
            }
        }

        // 6) last_used touch — best effort, direct DB, no cache flush
        try {
            $this->config->saveValueDirect(Config::XML_API_KEY_LAST_USED, date('Y-m-d H:i:s'));
        } catch (\Throwable $e) {
            // silent — verify still succeeded
        }

        return ['success' => true, 'status' => 200, 'error' => null, 'client_ip' => $clientIp];
    }

    // -------------------------------------------------------------- helpers

    private function fail(int $status, string $error, string $clientIp): array
    {
        return ['success' => false, 'status' => $status, 'error' => $error, 'client_ip' => $clientIp];
    }

    /** IPv6 has many spellings of one address (2a01:4f8::2, 2A01:04F8:0:0::2), so the binary form is compared. */
    public static function isInList(string $ip, string $list): bool
    {
        $address = self::packed($ip);

        return $address !== '' && in_array($address, array_map(self::packed(...), explode(',', $list)), true);
    }

    private static function packed(string $ip): string
    {
        $ip = trim($ip);
        $packed = filter_var($ip, FILTER_VALIDATE_IP) ? (string) inet_pton($ip) : '';

        // ::ffff:1.2.3.4 is how a server that listens on IPv6 writes 1.2.3.4.
        return strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff") ? substr($packed, 12) : $packed;
    }

    /**
     * DoWaba sends the key in two headers. Some servers do not pass the Authorization header to PHP;
     * X-Dowaba-Key arrives on every server. A key in the address of the request is not read, because web
     * servers write addresses to their access log.
     */
    private function providedKey(HttpRequest $request): string
    {
        $headers = function_exists('getallheaders') ? array_change_key_case((array) getallheaders()) : [];

        $authorization = [
            $request->getServer('HTTP_AUTHORIZATION'),
            $request->getServer('REDIRECT_HTTP_AUTHORIZATION'),
            $headers['authorization'] ?? '',
        ];
        foreach ($authorization as $value) {
            if (preg_match('/^Bearer\s+(\S+)$/i', trim((string) $value), $m)) {
                return $m[1];
            }
        }

        return trim((string) ($request->getServer('HTTP_X_DOWABA_KEY') ?: ($headers['x-dowaba-key'] ?? '')));
    }
}
