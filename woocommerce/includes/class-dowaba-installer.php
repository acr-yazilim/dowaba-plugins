<?php
namespace DowabaAI;

if (!defined('ABSPATH')) exit;

/**
 * Creates the log table and the default settings.
 */
final class Installer {

    /** Version 0.3 suggested these addresses for the list of allowed addresses. DoWaba left them on 2026-10-06. */
    private const RETIRED_ADDRESSES = ['178.105.68.170', '49.13.120.112'];
    private const CURRENT_ADDRESSES = ['116.202.235.124', '2a01:4f8:2b02:2d5::2'];

    /** Runs once, when the user activates the plugin. */
    public static function activate(): void {
        self::install();

        // Open the setup screen after the first activation, so the user does not have to look for it.
        if ((string) get_option('dowaba_ai_api_key_hash', '') === '') {
            update_option('dowaba_ai_open_setup', 1, false);
        }
    }

    /**
     * WordPress does not call the activation hook on updates, so the admin screen calls this too.
     * The second check repairs the store after the old 0.3 plugin was deleted: its uninstall script
     * removes the shared settings and the log table.
     */
    public static function maybe_install(): void {
        if (get_option('dowaba_ai_db_version') !== DOWABA_AI_VERSION || get_option('dowaba_ai_audit_retention_days') === false) {
            self::install();
        }
    }

    public static function install(): void {
        global $wpdb;

        $table   = $wpdb->prefix . DOWABA_AI_AUDIT_TABLE;
        $charset = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        // dbDelta needs two spaces after PRIMARY KEY and one field per line.
        dbDelta("CREATE TABLE $table (
            audit_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            function_slug varchar(64) NOT NULL,
            request_ip varchar(45) NOT NULL,
            status_code smallint(3) NOT NULL,
            duration_ms int(11) NOT NULL DEFAULT 0,
            error_message text NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (audit_id),
            KEY idx_created_at (created_at),
            KEY idx_function_slug (function_slug),
            KEY idx_status_code (status_code)
        ) $charset;");

        // add_option does not change a setting that already exists.
        add_option('dowaba_ai_status', 0);      // Off until the user presses "Connect".
        add_option('dowaba_ai_scope_read', 1);
        add_option('dowaba_ai_scope_write', 0); // Creating orders is off until the user turns it on.
        add_option('dowaba_ai_audit_retention_days', 30);
        add_option('dowaba_ai_ip_whitelist', '');
        add_option('dowaba_ai_api_key_hash', '');
        add_option('dowaba_ai_api_key_prefix', '');

        // Version 0.3 saved the time of the last call as a text ("2026-06-01 12:00:00"). Now it is a number.
        $last_used = get_option('dowaba_ai_api_key_last_used', 0);
        if (!is_numeric($last_used)) {
            update_option('dowaba_ai_api_key_last_used', (int) strtotime((string) $last_used), false);
        }

        self::replace_retired_addresses();

        update_option('dowaba_ai_db_version', DOWABA_AI_VERSION);
    }

    /**
     * A store that copied the old addresses would block DoWaba, and somebody else may own these addresses today.
     * Other addresses in the list stay. An empty list stays empty.
     */
    private static function replace_retired_addresses(): void {
        $list = array_filter(array_map('trim', explode(',', (string) get_option('dowaba_ai_ip_whitelist', ''))));
        $kept = array_diff($list, self::RETIRED_ADDRESSES);
        if (count($kept) < count($list)) {
            update_option('dowaba_ai_ip_whitelist', implode(', ', array_unique(array_merge($kept, self::CURRENT_ADDRESSES))));
        }
    }
}
