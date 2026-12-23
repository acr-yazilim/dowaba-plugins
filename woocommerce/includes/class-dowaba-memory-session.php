<?php
namespace DowabaAI;

if (!defined('ABSPATH')) exit;

/**
 * WooCommerce session that is never written to the database and never sets a cookie.
 * StoreCart uses it to calculate an order for a customer who is not on the website.
 */
final class MemorySession extends \WC_Session_Handler {

    public function init() {
        $this->_customer_id = 'dowaba_' . bin2hex(random_bytes(8));
        $this->_data        = [];
    }

    public function has_session() {
        return true;
    }

    public function set_customer_session_cookie($set) {}

    public function save_data($old_session_key = '') {}

    public function destroy_session() {
        $this->_data = [];
    }

    public function forget_session() {
        $this->_data = [];
    }
}
