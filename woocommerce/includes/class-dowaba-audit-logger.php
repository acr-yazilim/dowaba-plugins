<?php
namespace DowabaAI;

if (!defined('ABSPATH')) exit;

/**
 * Log of every DoWaba call: function, address, result and duration. No customer data is written.
 *
 * The log has its own table because WordPress has no built-in place for it.
 */
final class AuditLogger {

    /** Calls without a valid key: how many are written per minute. */
    private const MAX_REFUSED_PER_MINUTE = 30;

    /**
     * Log of a call that did not come from the connected DoWaba account.
     *
     * Everybody on the internet can send such calls. So the number of rows has a limit, and nothing is written
     * while the connection is off. Calls with a valid key use write() and are always in the log.
     */
    public static function write_refused(string $function_slug, string $request_ip, int $status_code, string $error_message): void {
        global $wpdb;

        if (!get_option('dowaba_ai_status')) {
            return;
        }

        // created_at has an index, so only the rows of the last minute are read.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the limit needs the current number.
        $written = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE created_at > %s AND (status_code IN (401, 503) OR error_message = %s)',
            $wpdb->prefix . DOWABA_AI_AUDIT_TABLE,
            gmdate('Y-m-d H:i:s', time() - MINUTE_IN_SECONDS),
            Auth::WRONG_ADDRESS
        ));
        if ($written < self::MAX_REFUSED_PER_MINUTE) {
            self::write($function_slug, $request_ip, $status_code, 0, $error_message);
        }
    }

    public static function write(string $function_slug, string $request_ip, int $status_code, int $duration_ms, ?string $error_message = null): void {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table, a write is never cached.
        $wpdb->insert(
            $wpdb->prefix . DOWABA_AI_AUDIT_TABLE,
            [
                'function_slug' => substr($function_slug, 0, 64),
                'request_ip'    => substr($request_ip, 0, 45),
                'status_code'   => $status_code,
                'duration_ms'   => $duration_ms,
                'error_message' => $error_message !== null ? mb_substr($error_message, 0, 500, 'UTF-8') : null,
                'created_at'    => current_time('mysql', true),
            ],
            ['%s', '%s', '%d', '%d', '%s', '%s']
        );

        // Delete old rows now and then (1 call in 500), so the table cannot grow without a limit.
        // WP-Cron is not used, because some stores turn it off.
        if (wp_rand(1, 500) === 1) {
            self::purge_old((int) get_option('dowaba_ai_audit_retention_days', 30));
        }
    }

    public static function get_logs(int $limit = 100, string $function_slug = '', int $status_code = 0): array {
        global $wpdb;

        // An empty filter matches every row.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the log must show the current rows.
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT function_slug, request_ip, status_code, duration_ms, error_message, created_at FROM %i
             WHERE (%s = \'\' OR function_slug = %s) AND (%d = 0 OR status_code = %d)
             ORDER BY audit_id DESC LIMIT %d',
            $wpdb->prefix . DOWABA_AI_AUDIT_TABLE,
            $function_slug,
            $function_slug,
            $status_code,
            $status_code,
            max(1, min(500, $limit))
        ), ARRAY_A);

        return $rows ?: [];
    }

    public static function purge_old(int $retention_days): int {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table, a delete is never cached.
        return (int) $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE created_at < %s',
            $wpdb->prefix . DOWABA_AI_AUDIT_TABLE,
            gmdate('Y-m-d H:i:s', time() - max(1, min(365, $retention_days)) * DAY_IN_SECONDS)
        ));
    }
}
