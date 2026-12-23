<?php
namespace DowabaAI;

if (!defined('ABSPATH')) exit;

/**
 * Setup screen: WooCommerce > DoWaba AI.
 *
 * Nothing leaves the store before the user presses "Connect to DoWaba".
 */
final class Admin {

    public const PAGE = 'dowaba-ai';
    private const CAPABILITY = 'manage_options';
    private const DOWABA_HOST = 'dowaba.com';

    public static function init(): void {
        add_action('admin_menu', [self::class, 'add_menu'], 60);
        add_action('admin_init', [Installer::class, 'maybe_install']);
        add_action('admin_init', [self::class, 'open_setup_after_activation']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);

        add_action('admin_post_dowaba_ai_connect', [self::class, 'handle_connect']);
        add_action('admin_post_dowaba_ai_disconnect', [self::class, 'handle_disconnect']);
        add_action('admin_post_dowaba_ai_save', [self::class, 'handle_save']);
        add_action('wp_ajax_dowaba_ai_new_key', [self::class, 'ajax_new_key']);
        add_action('wp_ajax_dowaba_ai_test', [self::class, 'ajax_test']);

        add_filter('plugin_action_links_' . plugin_basename(DOWABA_AI_PLUGIN_FILE), [self::class, 'add_settings_link']);
    }

    // ------------------------------------------------------------------ screen

    public static function add_menu(): void {
        add_submenu_page('woocommerce', __('DoWaba AI Chatbot', 'dowaba-ai-chatbot-for-woocommerce'), 'DoWaba AI', self::CAPABILITY, self::PAGE, [self::class, 'render_page']);
    }

    public static function page_url(array $args = []): string {
        return add_query_arg(['page' => self::PAGE] + $args, admin_url('admin.php'));
    }

    public static function add_settings_link(array $links): array {
        array_unshift($links, '<a href="' . esc_url(self::page_url()) . '">' . esc_html__('Settings', 'dowaba-ai-chatbot-for-woocommerce') . '</a>');
        return $links;
    }

    /** Opens the setup screen once, after the first activation. */
    public static function open_setup_after_activation(): void {
        if (!get_option('dowaba_ai_open_setup') || wp_doing_ajax() || !current_user_can(self::CAPABILITY)) {
            return;
        }
        // WP-CLI loads an admin page for each "wp plugin ..." command. A redirect would stop that command
        // without a message. The flag stays, so the owner still sees the setup screen in the browser.
        if (defined('WP_CLI') && WP_CLI) {
            return;
        }
        delete_option('dowaba_ai_open_setup');

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks whether several plugins were activated together.
        if (!isset($_GET['activate-multi']) && !is_network_admin()) {
            wp_safe_redirect(self::page_url());
            exit;
        }
    }

    public static function enqueue_assets(string $hook): void {
        if ($hook !== 'woocommerce_page_' . self::PAGE) {
            return;
        }
        wp_enqueue_style('dowaba-ai-admin', DOWABA_AI_PLUGIN_URL . 'assets/admin.css', [], DOWABA_AI_VERSION);
        wp_enqueue_script('dowaba-ai-admin', DOWABA_AI_PLUGIN_URL . 'assets/admin.js', [], DOWABA_AI_VERSION, true);
        wp_localize_script('dowaba-ai-admin', 'dowabaAiAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('dowaba_ai_ajax'),
            'text'    => [
                'confirmReconnect'  => __('The current access key will stop working. DoWaba must be connected again. Continue?', 'dowaba-ai-chatbot-for-woocommerce'),
                'confirmDisconnect' => __('The chatbot will no longer see your products and orders. Continue?', 'dowaba-ai-chatbot-for-woocommerce'),
                'copied'            => __('Copied', 'dowaba-ai-chatbot-for-woocommerce'),
                'copyFailed'        => __('Select the text and copy it yourself.', 'dowaba-ai-chatbot-for-woocommerce'),
                'testing'           => __('Checking…', 'dowaba-ai-chatbot-for-woocommerce'),
                'failed'            => __('The request failed. Reload the page and try again.', 'dowaba-ai-chatbot-for-woocommerce'),
            ],
        ]);
    }

    public static function render_page(): void {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to open this page.', 'dowaba-ai-chatbot-for-woocommerce'));
        }

        $dowaba_ai = [
            'connected'    => get_option('dowaba_ai_status') && get_option('dowaba_ai_api_key_hash'),
            'last_call'    => (int) get_option('dowaba_ai_api_key_last_used', 0),
            'manifest_url' => self::manifest_url(),
            'language'     => str_starts_with(get_user_locale(), 'tr') ? 'tr' : 'en',
            'warnings'     => self::address_warnings(home_url()),
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only selects a message.
            'message'      => isset($_GET['dowaba_ai_message']) ? sanitize_key(wp_unslash($_GET['dowaba_ai_message'])) : '',
            'log'          => AuditLogger::get_logs(20),
        ];
        include DOWABA_AI_PLUGIN_DIR . 'admin/views/settings.php';
    }

    public static function manifest_url(): string {
        $base_url = Manifest::base_url();
        return $base_url . '/manifest';
    }

    /**
     * Reasons why DoWaba cannot reach the store, known before the user tries.
     *
     * @return string[]
     */
    public static function address_warnings(string $home_url): array {
        $host = strtolower((string) wp_parse_url($home_url, PHP_URL_HOST));

        if ($host === 'localhost' || !str_contains($host, '.') || preg_match('/\.(test|local|localhost|internal|invalid)$/', $host)
            || (filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))) {
            return [__('This store runs on a local address, so DoWaba cannot reach it from the internet. Connect after you move the store to its public address.', 'dowaba-ai-chatbot-for-woocommerce')];
        }
        if (wp_parse_url($home_url, PHP_URL_SCHEME) !== 'https') {
            return [__('This store does not use https. The access key would travel without encryption. Install an SSL certificate before you connect.', 'dowaba-ai-chatbot-for-woocommerce')];
        }
        return [];
    }

    // ------------------------------------------------------------------ form actions

    /**
     * Creates the access key, turns the connection on and opens DoWaba with the store already filled in.
     */
    public static function handle_connect(): void {
        self::require_permission('dowaba_ai_connect');

        $plain_key = Auth::generate_key();
        update_option('dowaba_ai_status', 1);

        add_filter('allowed_redirect_hosts', static fn(array $hosts): array => array_merge($hosts, [self::DOWABA_HOST]));
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in require_permission().
        wp_safe_redirect(self::connect_url($plain_key, isset($_POST['dowaba_ai_new_account'])));
        exit;
    }

    /**
     * The key is in the part after "#". Browsers do not send that part to any server, so it does not
     * appear in log files.
     */
    public static function connect_url(string $plain_key, bool $new_account = false): string {
        $query = ['platform' => 'woocommerce', 'manifest' => rawurlencode(self::manifest_url())];
        if ($new_account) {
            $query['signup'] = '1';
        }
        return add_query_arg($query, 'https://' . self::DOWABA_HOST . '/admin/connect') . '#k=' . rawurlencode($plain_key);
    }

    public static function handle_disconnect(): void {
        self::require_permission('dowaba_ai_disconnect');
        Auth::disconnect();
        self::back_to_page('disconnected');
    }

    public static function handle_save(): void {
        self::require_permission('dowaba_ai_save');

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in require_permission().
        $ip_list   = isset($_POST['dowaba_ai_ip_whitelist']) ? sanitize_text_field(wp_unslash($_POST['dowaba_ai_ip_whitelist'])) : '';
        $retention = isset($_POST['dowaba_ai_audit_retention_days']) ? absint($_POST['dowaba_ai_audit_retention_days']) : 30;

        update_option('dowaba_ai_scope_read', isset($_POST['dowaba_ai_scope_read']) ? 1 : 0);
        update_option('dowaba_ai_scope_write', isset($_POST['dowaba_ai_scope_write']) ? 1 : 0);
        update_option('dowaba_ai_audit_retention_days', max(1, min(365, $retention)));
        // phpcs:enable

        // A wrong address would lock DoWaba out without a visible reason, so it is not saved.
        $parsed = Auth::parse_ip_list($ip_list);
        if ($parsed['invalid']) {
            self::back_to_page('bad_ip');
        }
        update_option('dowaba_ai_ip_whitelist', implode(', ', $parsed['valid']));
        self::back_to_page('saved');
    }

    private static function require_permission(string $action): void {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to do this.', 'dowaba-ai-chatbot-for-woocommerce'), '', ['response' => 403]);
        }
        check_admin_referer($action);
    }

    private static function back_to_page(string $message): void {
        wp_safe_redirect(self::page_url(['dowaba_ai_message' => $message]));
        exit;
    }

    // ------------------------------------------------------------------ buttons in "Advanced"

    private static function require_ajax_permission(): void {
        if (!current_user_can(self::CAPABILITY)) {
            wp_send_json_error(['message' => __('You are not allowed to do this.', 'dowaba-ai-chatbot-for-woocommerce')], 403);
        }
        check_ajax_referer('dowaba_ai_ajax', 'nonce');
    }

    /** For users who connect by copy and paste. The key is shown once. */
    public static function ajax_new_key(): void {
        self::require_ajax_permission();
        $plain_key = Auth::generate_key();
        update_option('dowaba_ai_status', 1);
        wp_send_json_success(['key' => $plain_key]);
    }

    public static function ajax_test(): void {
        self::require_ajax_permission();
        $problem = self::find_connection_problem();
        $problem === ''
            ? wp_send_json_success(['message' => __('The store answers correctly. DoWaba can connect.', 'dowaba-ai-chatbot-for-woocommerce')])
            : wp_send_json_error(['message' => $problem]);
    }

    /** Calls the store the way DoWaba does. Returns an empty string if everything works. */
    private static function find_connection_problem(): string {
        $response = wp_remote_get(self::manifest_url(), ['timeout' => 10]);
        if (is_wp_error($response)) {
            /* translators: %s: error message */
            return sprintf(__('The store does not answer: %s', 'dowaba-ai-chatbot-for-woocommerce'), $response->get_error_message());
        }

        $status   = (int) wp_remote_retrieve_response_code($response);
        $manifest = json_decode(wp_remote_retrieve_body($response), true);
        if ($status !== 200 || !is_array($manifest) || empty($manifest['functions'])) {
            /* translators: %d: HTTP status code */
            return sprintf(__('The address answers with code %d instead of the function list. A security, maintenance or cache plugin may block the WordPress REST API.', 'dowaba-ai-chatbot-for-woocommerce'), $status);
        }

        // Some servers remove the "Authorization" header. A wrong key shows whether it arrives.
        $response = wp_remote_get(Manifest::base_url() . '/categories', [
            'timeout' => 10,
            'headers' => ['Authorization' => 'Bearer connection-test'],
        ]);
        $answer = is_wp_error($response) ? [] : json_decode(wp_remote_retrieve_body($response), true);
        if (get_option('dowaba_ai_status') && ($answer['message'] ?? '') !== 'Invalid bearer token') {
            return __('Your server removes the "Authorization" header, so DoWaba cannot sign in. Ask your hosting company to pass this header to PHP.', 'dowaba-ai-chatbot-for-woocommerce');
        }
        return '';
    }
}
