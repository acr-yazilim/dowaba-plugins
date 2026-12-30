<?php
/**
 * DoWaba AI for PrestaShop - API key and IP check
 *
 * Every request of DoWaba carries the API key: "Authorization: Bearer psm_...".
 * The shop stores only the SHA-256 hash of the key, so a database copy does not reveal it.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaAuth
{
    /** Addresses DoWaba calls from. Shown in the help text of the IP setting. */
    public const DOWABA_IPS = ['116.202.235.124', '2a01:4f8:2b02:2d5::2'];

    /** Error code while the connection is off. These requests are not logged. */
    public const SWITCHED_OFF = 'module_disabled';

    /**
     * @throws DowabaApiException when the request may not continue
     */
    public static function check(): void
    {
        if (!(int) Configuration::get('DOWABA_AI_STATUS')) {
            throw new DowabaApiException(503, self::SWITCHED_OFF, 'The shop owner switched the connection off.');
        }

        $key = preg_match('/^Bearer\s+(\S+)$/i', self::authHeader(), $match) ? $match[1] : '';
        $isNext = self::isNextKey($key);
        if (!$isNext && !self::isCurrentKey($key)) {
            throw new DowabaApiException(401, 'invalid_api_key', 'The API key is missing or was replaced. Connect the shop again from the module page.');
        }

        // A list with only mistakes in it refuses everybody. The owner wanted a restriction, so open would be wrong.
        $list = trim((string) Configuration::get('DOWABA_AI_IP_WHITELIST'));
        if ('' !== $list && !self::ipInList(self::clientIp(), self::parseIps($list)['valid'])) {
            throw new DowabaApiException(403, 'ip_not_allowed', 'The IP restriction of the module blocks DoWaba.');
        }

        if ($isNext) {
            self::useNextKey();
        }
        self::rememberUse();
    }

    private static function isCurrentKey(string $key): bool
    {
        $hash = (string) Configuration::get('DOWABA_AI_API_KEY_HASH');

        return '' !== $key && '' !== $hash && hash_equals($hash, hash('sha256', $key));
    }

    /**
     * The screen sends a new key to DoWaba (see DowabaScreen). When the answer of DoWaba gets lost, the shop
     * does not know which key DoWaba has. So the old key works until DoWaba uses the new one.
     */
    private static function isNextKey(string $key): bool
    {
        $next = explode(' ', (string) Configuration::get('DOWABA_AI_API_KEY_NEXT'));

        return '' !== $key && 2 === count($next) && hash_equals($next[1], hash('sha256', $key));
    }

    /** A key that does not open anything yet. */
    public static function newKey(): string
    {
        return 'psm_' . bin2hex(random_bytes(32));
    }

    /** Creates a new key. The old key stops working at once. */
    public static function generateKey(): string
    {
        $key = self::prepareKey(self::newKey());
        self::useNextKey();

        return $key;
    }

    /** From now on this key works too, next to the old one. */
    public static function prepareKey(string $key): string
    {
        Configuration::updateValue('DOWABA_AI_API_KEY_NEXT', substr($key, 0, 12) . ' ' . hash('sha256', $key));

        return $key;
    }

    /** From now on only the prepared key works. */
    public static function useNextKey(): void
    {
        list($prefix, $hash) = explode(' ', (string) Configuration::get('DOWABA_AI_API_KEY_NEXT')) + ['', ''];
        if ('' !== $hash) {
            Configuration::updateValue('DOWABA_AI_API_KEY_HASH', $hash);
            Configuration::updateValue('DOWABA_AI_API_KEY_PREFIX', $prefix);
            Configuration::updateValue('DOWABA_AI_API_KEY_LAST_USED', '');
            Configuration::updateValue('DOWABA_AI_API_KEY_NEXT', '');
        }
    }

    /** No key works any more. */
    public static function removeKeys(): void
    {
        foreach (['HASH', 'PREFIX', 'LAST_USED', 'NEXT'] as $name) {
            Configuration::updateValue('DOWABA_AI_API_KEY_' . $name, '');
        }
    }

    /** The module page shows this time as "last request". Written at most once a minute. */
    private static function rememberUse(): void
    {
        $last = strtotime((string) Configuration::get('DOWABA_AI_API_KEY_LAST_USED'));
        if (!$last || time() - $last >= 60) {
            Configuration::updateValue('DOWABA_AI_API_KEY_LAST_USED', date('Y-m-d H:i:s'));
        }
    }

    /**
     * Splits the text of the IP setting (commas, spaces or new lines).
     *
     * @return array Keys: valid, invalid
     */
    public static function parseIps(string $text): array
    {
        $result = ['valid' => [], 'invalid' => []];
        foreach (preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY) as $ip) {
            $result[false === filter_var($ip, FILTER_VALIDATE_IP) ? 'invalid' : 'valid'][] = $ip;
        }

        return $result;
    }

    /** Compares packed addresses: the same IPv6 address can be written in several ways. */
    public static function ipInList(string $ip, array $list): bool
    {
        $packed = @inet_pton($ip);
        foreach ($list as $allowed) {
            if (false !== $packed && $packed === @inet_pton($allowed)) {
                return true;
            }
        }

        return false;
    }

    private static function authHeader(): string
    {
        // Some servers (PHP as CGI) pass the header under another name.
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $name) {
            if (!empty($_SERVER[$name])) {
                return trim((string) $_SERVER[$name]);
            }
        }
        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if ('authorization' === strtolower($name)) {
                    return trim((string) $value);
                }
            }
        }

        return '';
    }

    public static function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }
}
