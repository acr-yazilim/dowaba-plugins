<?php
namespace Opencart\System\Library\Extension\DowabaAi;

/**
 * DoWaba isteğini doğrular: eklenti açık mı, anahtar doğru mu, istek izinli adresten mi geldi.
 *
 * Mağazada anahtarın kendisi değil sha256 özeti durur. Sonuçtaki `log` alanı isteğin kayda yazılıp yazılmayacağını
 * söyler: kapalı ya da kaldırılmış eklenti hiçbir şey yazmaz.
 *
 * NOT: OC3 ve OC4 kopyaları sınıf adı dışında birebir aynıdır (test/run.sh denetler).
 */
final class Auth {

    const LAST_USED = 'module_dowaba_ai_api_key_last_used';

    /** @return array ['success' => bool, 'status' => HTTP kodu, 'error' => string, 'client_ip' => string, 'log' => bool] */
    public static function verify($registry) {
        $config = $registry->get('config');
        $request = $registry->get('request');
        // X-Forwarded-For gibi başlıklar taklit edilebilir; yalnız bağlantının gerçek adresi kullanılır.
        $ip = (string) ($request->server['REMOTE_ADDR'] ?? '');

        if (!$config->get('module_dowaba_ai_status')) {
            return self::result(503, 'Dowaba AI module is disabled', $ip, false);
        }
        // Kaldırılan modülün dosyaları ve anahtarı yerinde kalabilir; mağaza sahibi kaldırdıysa API kapalıdır.
        $installed = $registry->get('db')->query("SELECT `code` FROM `" . DB_PREFIX . "extension` WHERE `type` = 'module' AND `code` = 'dowaba' LIMIT 1");
        if (!$installed->num_rows) {
            return self::result(503, 'Dowaba AI module is not installed', $ip, false);
        }
        $storedHash = (string) $config->get('module_dowaba_ai_api_key_hash');
        if ($storedHash === '') {
            return self::result(503, 'API key not yet generated', $ip, false);
        }

        $key = self::providedKey($request);
        if ($key === '') {
            return self::result(401, 'Bearer token required', $ip);
        }
        if (!preg_match('/^opc_[a-f0-9]{32,128}$/i', $key) || !hash_equals($storedHash, hash('sha256', $key))) {
            return self::result(401, 'Invalid bearer token', $ip);
        }

        $allowed = trim((string) $config->get('module_dowaba_ai_ip_whitelist'));
        if ($allowed !== '' && !self::ipInList($ip, $allowed)) {
            return self::result(403, 'IP not whitelisted', $ip);
        }

        self::rememberUse($registry);

        return self::result(200, '', $ip);
    }

    private static function result(int $status, string $error, string $ip, bool $log = true) {
        return ['success' => $status === 200, 'status' => $status, 'error' => $error, 'client_ip' => $ip, 'log' => $log];
    }

    /**
     * DoWaba anahtarı iki başlıkta gönderir. Bazı sunucular Authorization başlığını PHP'ye geçirmez; X-Dowaba-Key
     * her sunucuda gelir.
     */
    private static function providedKey($request) {
        $server = $request->server;
        $headers = function_exists('getallheaders') ? array_change_key_case((array) getallheaders(), CASE_LOWER) : [];

        foreach ([$server['HTTP_AUTHORIZATION'] ?? '', $server['REDIRECT_HTTP_AUTHORIZATION'] ?? '', $headers['authorization'] ?? ''] as $value) {
            if (is_string($value) && preg_match('/^Bearer\s+(\S+)$/i', trim($value), $match)) return $match[1];
        }
        foreach ([$server['HTTP_X_DOWABA_KEY'] ?? '', $headers['x-dowaba-key'] ?? ''] as $value) {
            if (is_string($value) && trim($value) !== '') return trim($value);
        }

        // YALNIZ ESKİ BAĞLANTI: 0.2.19 - 0.2.22 manifesti anahtarı adresteki `token` alanında gönderir. O sürümle bağlanan
        // mağaza bağlantısını yenileyene kadar çalışsın diye okunur. Yeni manifest anahtarı adrese hiç yazmaz.
        $token = $request->get['token'] ?? '';

        return is_string($token) ? trim($token) : '';
    }

    /** IPv6 aynı adresi birçok biçimde yazar (2a01:4f8::2, 2A01:04F8:0:0::2); ikili biçim karşılaştırılır. */
    private static function ipInList(string $ip, string $list) {
        $address = self::packedIp($ip);
        if ($address === '') return false;

        foreach (explode(',', $list) as $entry) {
            if (self::packedIp(trim($entry)) === $address) return true;
        }
        return false;
    }

    private static function packedIp(string $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) return '';  // inet_pton geçersiz adreste uyarı üretir

        $packed = (string) inet_pton($ip);
        // ::ffff:1.2.3.4, IPv6 dinleyen sunucunun 1.2.3.4 için yazdığı biçimdir.
        return strlen($packed) === 16 && strpos($packed, "\0\0\0\0\0\0\0\0\0\0\xff\xff") === 0 ? substr($packed, 12) : $packed;
    }

    /** Ekrandaki "son istek" zamanı. Her istekte yazmamak için en çok dakikada bir güncellenir. */
    private static function rememberUse($registry) {
        try {
            $last = strtotime((string) $registry->get('config')->get(self::LAST_USED));
            if ($last && abs(time() - $last) < 60) return;

            $db = $registry->get('db');
            $db->query("UPDATE `" . DB_PREFIX . "setting` SET `value` = '" . $db->escape(date('Y-m-d H:i:s')) . "' WHERE `code` = 'module_dowaba_ai' AND `key` = '" . self::LAST_USED . "'");
        } catch (\Throwable $e) {
            // Yalnız bilgi amaçlıdır; yazılamazsa istek yine yanıtlanır.
        }
    }
}
