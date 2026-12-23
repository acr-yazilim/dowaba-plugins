<?php
/**
 * DoWaba AI for PrestaShop - Database tables
 *
 * Creates and updates the two tables of the module. Safe to run more than once, so the installer and
 * the upgrade script both call install().
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaSchema
{
    public static function install(): bool
    {
        $options = ' ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $db = Db::getInstance();

        // One row per request from DoWaba. Helps to find a connection problem.
        $audit = $db->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'dowaba_audit` (
                audit_id      BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                function_slug VARCHAR(64) NOT NULL,
                request_ip    VARCHAR(45) NOT NULL,
                status_code   SMALLINT(3) NOT NULL,
                duration_ms   INT(11) NOT NULL DEFAULT 0,
                error_message TEXT NULL,
                created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (audit_id),
                INDEX idx_created_at (created_at),
                INDEX idx_function_slug (function_slug),
                INDEX idx_status_code (status_code)
            )' . $options
        );

        // Order summaries that wait for the "yes" of the customer (see DowabaOrderPreview).
        $preview = $db->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'dowaba_preview` (
                preview_id VARCHAR(40) NOT NULL,
                payload    LONGTEXT NOT NULL,
                expires_at DATETIME NOT NULL,
                PRIMARY KEY (preview_id),
                INDEX idx_expires (expires_at)
            )' . $options
        );

        return $audit && $preview && self::addPreviewColumns();
    }

    /** Added in 0.2.10. */
    private static function addPreviewColumns(): bool
    {
        $table = '`' . _DB_PREFIX_ . 'dowaba_preview`';
        $columns = [
            'state' => "ADD COLUMN state VARCHAR(12) NOT NULL DEFAULT 'open'",
            'id_order' => 'ADD COLUMN id_order INT(10) UNSIGNED NOT NULL DEFAULT 0',
        ];
        foreach ($columns as $name => $change) {
            if (!Db::getInstance()->executeS('SHOW COLUMNS FROM ' . $table . " LIKE '" . $name . "'")
                && !Db::getInstance()->execute('ALTER TABLE ' . $table . ' ' . $change)) {
                return false;
            }
        }

        return true;
    }

    public static function uninstall(): bool
    {
        return Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'dowaba_audit`')
            && Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'dowaba_preview`');
    }
}
