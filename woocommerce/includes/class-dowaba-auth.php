<?php
namespace DowabaAI;

if (!defined('ABSPATH')) exit;

/**
 * Decides whether a REST request comes from the connected DoWaba account.
 *
 * Only the SHA-256 hash of the key is stored. The key itself is shown or handed over once.
 */
final class Auth {

    /** Answer to a correct key from an address that is not on the list. */
    public const WRONG_ADDRESS = 'IP not whitelisted';

    /**
     * @return array{success: bool, status: int, error: string|null, client_ip: string}
     */
    public static function verify(\WP_REST_Request $request): array {
        $client_ip = self::client_ip();

        if (!get_option('dowaba_ai_status')) {
            return self::fail(503, 'DoWaba AI module is disabled', $client_ip);
        }

        $auth_header = $request->get_header('Authorization');
        if (!$auth_header || !preg_match('/^Bearer\s+(\S+)$/i', $auth_header, $m)) {
            return self::fail(401, 'Bearer token required', $client_ip);
        }
        if (!preg_match('/^wcm_[a-f0-9]{32,128}$/i', $m[1])) {
            return self::fail(401, 'Invalid bearer token', $client_ip);
        }

        $stored_hash = (string) get_option('dowaba_ai_api_key_hash', '');
        if ($stored_hash === '') {
            return self::fail(503, 'API key not yet generated', $client_ip);
        }
        if (!hash_equals($stored_hash, hash('sha256', $m[1]))) {
            return self::fail(401, 'Invalid bearer token', $client_ip);
        }

        $ip_whitelist = trim((string) get_option('dowaba_ai_ip_whitelist', ''));
        if ($ip_whitelist !== '' && !self::ip_in_list($client_ip, $ip_whitelist)) {
            return self::fail(403, self::WRONG_ADDRESS, $client_ip);
        }

        self::remember_use();

        return ['success' => true, 'status' => 200, 'error' => null, 'client_ip' => $client_ip];
    }

    private static function fail(int $status, string $error, string $client_ip): array {
        return ['success' => false, 'status' => $status, 'error' => $error, 'client_ip' => $client_ip];
    }

    /** The setup screen shows this time as "last call". One write per minute is enough. */
    private static function remember_use(): void {
        if (time() - (int) get_option('dowaba_ai_api_key_last_used', 0) >= MINUTE_IN_SECONDS) {
            update_option('dowaba_ai_api_key_last_used', time(), false);
        }
    }

    public static function client_ip(): string {
        // X-Forwarded-For is not used, because any caller can write it.
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    /**
     * Is the address in a comma separated list of addresses and CIDR ranges (IPv4 and IPv6)?
     */
    public static function ip_in_list(string $ip, string $list): bool {
        $address = inet_pton($ip);
        if ($address === false) {
            return false;
        }

        foreach (self::parse_ip_list($list)['valid'] as $entry) {
            [$network, $bits] = array_pad(explode('/', $entry, 2), 2, null);
            $network = inet_pton($network);
            if (strlen($network) !== strlen($address)) {
                continue; // One is IPv4, the other is IPv6.
            }

            $bits = $bits === null ? strlen($address) * 8 : (int) $bits;
            // Mask with the first $bits bits set, for example /12 = ff f0 00 00.
            $mask = str_repeat("\xff", intdiv($bits, 8));
            if ($bits % 8) {
                $mask .= chr((0xff << (8 - $bits % 8)) & 0xff);
            }
            $mask = str_pad($mask, strlen($address), "\0");

            if (($address & $mask) === ($network & $mask)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return array{valid: string[], invalid: string[]}
     */
    public static function parse_ip_list(string $list): array {
        $result = ['valid' => [], 'invalid' => []];

        foreach (array_filter(array_map('trim', explode(',', $list)), 'strlen') as $entry) {
            [$ip, $bits] = array_pad(explode('/', $entry, 2), 2, null);
            $max_bits = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 128 : 32;
            $ok = filter_var($ip, FILTER_VALIDATE_IP) !== false
                && ($bits === null || (ctype_digit($bits) && (int) $bits >= 1 && (int) $bits <= $max_bits));
            $result[$ok ? 'valid' : 'invalid'][] = $entry;
        }
        return $result;
    }

    /**
     * Creates a new key and stores its hash. The previous key stops working at once.
     *
     * @return string The key. It cannot be read again later.
     */
    public static function generate_key(): string {
        $plain_key = 'wcm_' . bin2hex(random_bytes(32));

        update_option('dowaba_ai_api_key_hash', hash('sha256', $plain_key));
        update_option('dowaba_ai_api_key_prefix', substr($plain_key, 0, 12));
        update_option('dowaba_ai_api_key_last_used', 0, false);

        return $plain_key;
    }

    /** Turns the connection off and forgets the key. */
    public static function disconnect(): void {
        update_option('dowaba_ai_status', 0);
        update_option('dowaba_ai_api_key_hash', '');
        update_option('dowaba_ai_api_key_prefix', '');
        update_option('dowaba_ai_api_key_last_used', 0, false);
    }
}
