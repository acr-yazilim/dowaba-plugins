<?php
/**
 * Runs when the user deletes the plugin (not when it is deactivated).
 * Removes the settings, the open order previews and the log table. Orders stay in the store.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- WordPress has no function to delete options by prefix or to drop a table.
$wpdb->query($wpdb->prepare(
    'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s',
    $wpdb->options,
    $wpdb->esc_like('dowaba_ai_') . '%',
    $wpdb->esc_like('_transient_dowaba_ai_') . '%',
    $wpdb->esc_like('_transient_timeout_dowaba_ai_') . '%'
));
$wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'dowaba_audit'));
// phpcs:enable

wp_cache_flush();
