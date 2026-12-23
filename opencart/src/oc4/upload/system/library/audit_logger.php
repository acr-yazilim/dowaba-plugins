<?php
namespace Opencart\System\Library\Extension\DowabaAi;

/**
 * İstek kaydı: DoWaba'nın hangi fonksiyonu ne zaman çağırdığı ve sonucu. Mağaza sahibi yönetim ekranında görür.
 * Kayıtta anahtar, müşteri bilgisi ve istek içeriği yoktur.
 *
 * NOT: OC3 ve OC4 kopyaları sınıf adı dışında birebir aynıdır (test/run.sh denetler).
 */
final class AuditLogger {

    /** Anahtarsız ya da yanlış anahtarlı istekler dışarıdan sınırsız gelebilir; dakikada en çok bu kadarı yazılır. */
    const REFUSED_LINES_PER_MINUTE = 30;

    /** Kurulumda ve yönetim ekranı açılınca çağrılır; API isteklerinde çağrılmaz. */
    public static function createTable($registry) {
        $registry->get('db')->query("
            CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "dowaba_audit` (
                `audit_id`       INT(11) NOT NULL AUTO_INCREMENT,
                `function_slug`  VARCHAR(64) NOT NULL,
                `request_ip`     VARCHAR(45) NOT NULL,
                `status_code`    SMALLINT(3) NOT NULL,
                `duration_ms`    INT(11) NOT NULL DEFAULT 0,
                `error_message`  TEXT NULL,
                `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`audit_id`),
                INDEX `idx_created_at`   (`created_at`),
                INDEX `idx_function_slug`(`function_slug`),
                INDEX `idx_status_code`  (`status_code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public static function write($registry, string $function, string $ip, int $status, int $durationMs, string $error = '') {
        try {
            $db = $registry->get('db');

            if ($status === 401) {
                // Yalnız son dakikanın satırlarını okur (created_at dizini).
                $recent = $db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "dowaba_audit` WHERE `created_at` > DATE_SUB(NOW(), INTERVAL 1 MINUTE) AND `status_code` = 401");
                if ((int) $recent->row['total'] >= self::REFUSED_LINES_PER_MINUTE) return;
            }

            $db->query("INSERT INTO `" . DB_PREFIX . "dowaba_audit` (`function_slug`, `request_ip`, `status_code`, `duration_ms`, `error_message`, `created_at`) VALUES ('"
                . $db->escape(substr($function, 0, 64)) . "', '" . $db->escape(substr($ip, 0, 45)) . "', " . $status . ", " . $durationMs . ", "
                . ($error === '' ? 'NULL' : "'" . $db->escape(substr($error, 0, 500)) . "'") . ", NOW())");

            // Zamanlanmış iş gerekmez: yaklaşık her 200 istekten biri süresi dolan kayıtları siler.
            if (random_int(1, 200) === 1) {
                self::purgeOld($registry);
                OrderPreview::purgeExpired($registry);
            }
        } catch (\Throwable $e) {
            // Kayıt yazılamazsa müşteriye verilen yanıt bozulmaz.
        }
    }

    public static function purgeOld($registry) {
        $days = max(1, min(365, (int) $registry->get('config')->get('module_dowaba_ai_audit_retention_days') ?: 30));
        $registry->get('db')->query("DELETE FROM `" . DB_PREFIX . "dowaba_audit` WHERE `created_at` < DATE_SUB(NOW(), INTERVAL " . $days . " DAY)");
    }
}
