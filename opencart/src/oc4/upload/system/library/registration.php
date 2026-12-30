<?php
namespace Opencart\System\Library\Extension\DowabaAi;

require_once __DIR__ . '/store_url.php';

final class Registration {
    const SETTING = 'module_dowaba_ai_screen';
    const PROOF_SECONDS = 300;
    private static $registry;

    public static function init($registry) {
        self::$registry = $registry;
    }

    public static function current(): array {
        $data = self::read();
        return isset($data['install']) && StoreUrl::base(self::$registry) === $data['address'] ? $data : [];
    }

    public static function otherAddress(): string {
        $data = self::read();
        return isset($data['install']) && StoreUrl::base(self::$registry) !== $data['address'] ? $data['address'] : '';
    }

    public static function exists(): bool {
        return self::setting() !== '';
    }

    public static function setting(): string {
        return (string)self::$registry->get('config')->get(self::SETTING);
    }

    public static function begin(): string {
        $secret = bin2hex(random_bytes(32));
        self::write(['secret' => $secret, 'address' => StoreUrl::base(self::$registry), 'proof_until' => time() + self::PROOF_SECONDS]);
        return $secret;
    }

    public static function finish(string $install, string $sent) {
        $data = self::read();
        unset($data['proof_until']);
        self::write($data + ['install' => $install, 'sent' => $sent]);
    }

    public static function update(array $fields) {
        self::write(array_merge(self::read(), $fields));
    }

    /** Separate setting group: saving the manual options must not replace a registration in progress. */
    public static function restore(string $setting = '') {
        $db = self::$registry->get('db');
        $table = '`' . DB_PREFIX . 'setting`';
        $where = "`store_id` = 0 AND `code` = '" . self::SETTING . "' AND `key` = '" . self::SETTING . "'";
        if ($setting === '') {
            $db->query("DELETE FROM $table WHERE $where");
        } elseif ($db->query("SELECT setting_id FROM $table WHERE $where LIMIT 1")->num_rows) {
            $db->query("UPDATE $table SET `value` = '" . $db->escape($setting) . "' WHERE $where");
        } else {
            $db->query("INSERT INTO $table (`store_id`, `code`, `key`, `value`, `serialized`) VALUES (0, '"
                . self::SETTING . "', '" . self::SETTING . "', '" . $db->escape($setting) . "', 0)");
        }
        self::$registry->get('config')->set(self::SETTING, $setting);
    }

    public static function proof($nonce) {
        if (!is_string($nonce) || !preg_match('/^[0-9a-f]{64}$/iD', $nonce)) return null;
        $data = self::read();
        if (($data['proof_until'] ?? 0) <= time() || $data['address'] !== StoreUrl::base(self::$registry)) return null;
        return hash_hmac('sha256', 'dowaba-store-proof|' . $nonce, $data['secret']);
    }

    private static function key(string $purpose): string {
        $root = hash('sha256', (defined('DB_PASSWORD') ? DB_PASSWORD : '') . '|'
            . (defined('DIR_STORAGE') ? DIR_STORAGE : '') . '|dowaba_screen', true);
        return hash_hmac('sha256', $purpose, $root, true);
    }

    private static function write(array $data) {
        $iv = random_bytes(16);
        $json = json_encode($data);
        $cipher = $json === false ? false : openssl_encrypt($json, 'aes-256-cbc', self::key('enc'), OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) throw new \RuntimeException('Encryption failed');
        $payload = $iv . $cipher;
        self::restore(base64_encode(hash_hmac('sha256', $payload, self::key('mac'), true) . $payload));
    }

    private static function read(): array {
        $raw = base64_decode(self::setting(), true);
        if ($raw === false || strlen($raw) < 64 || strlen($raw) % 16 !== 0) return [];
        $payload = substr($raw, 32);
        if (!hash_equals(hash_hmac('sha256', $payload, self::key('mac'), true), substr($raw, 0, 32))) return [];
        $json = openssl_decrypt(substr($payload, 16), 'aes-256-cbc', self::key('enc'), OPENSSL_RAW_DATA, substr($payload, 0, 16));
        $data = json_decode((string)$json, true);
        return isset($data['secret'], $data['address']) ? $data : [];
    }
}
