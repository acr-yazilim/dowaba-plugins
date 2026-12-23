<?php
// NOT: OC3 ve OC4 dil dosyaları birebir aynıdır; birini değiştirince ötekine kopyala (test/run.sh denetler).

// Heading
$_['heading_title']            = 'DoWaba AI';

// Text
$_['text_extension']           = 'Extensions';
$_['text_success']             = 'Settings saved.';

// Connect card (the first thing the store owner sees)
$_['text_connect_title']       = 'Connect your store to DoWaba';
$_['text_connect_desc']        = 'DoWaba is an AI assistant that answers your customers on WhatsApp, Instagram, Messenger, Telegram, e-mail and your website chat. Once connected, it answers with the products, prices and stock of this store.';
$_['button_connect']           = 'Connect to DoWaba';
$_['text_connect_how']         = 'One click creates a private key, switches this module on and opens DoWaba in a new tab with the form already filled in. There you choose your business and press "Connect & Import".';
$_['text_no_account']          = 'New to DoWaba?';
$_['text_no_account_desc']     = 'Create a free account and add your business first. Then come back here and press the button.';
$_['button_register']          = 'Create a free account';
$_['link_pricing']             = 'Prices';
$_['text_connect_scope']       = 'DoWaba can read products, stock, categories, orders and customer records. It cannot create orders unless you allow it under Settings.';

// Connection state
$_['text_state_on']            = 'The module is on and a key is in place.';
$_['text_state_off']           = 'Not connected yet.';
$_['text_last_request']        = 'Last request from DoWaba: %s';
$_['text_no_request']          = 'DoWaba has not sent a request yet. If you did not finish the step in DoWaba, press the button again.';
$_['text_confirm_reconnect']   = 'A new key will be created and the current key will stop working right away. In DoWaba, tick "Replace existing connection" before you press "Connect & Import". Continue?';
$_['text_connect_opened']      = 'DoWaba opened in a new tab. Choose your business there and press "Connect & Import".';
$_['text_connect_blocked']     = 'Your browser blocked the new tab. Open DoWaba with this link:';
$_['link_open_dowaba']         = 'Open DoWaba';

// Connection check
$_['button_test']              = 'Check connection';
$_['text_check_ok']            = 'Your store is ready: DoWaba can use %s functions.';
$_['error_check_disabled']     = 'The module is off. Press "Connect to DoWaba" or set Status to Enabled under Settings.';
$_['error_check_no_key']       = 'There is no key yet. Press "Connect to DoWaba".';
$_['error_check_unreachable']  = 'The store could not open its own address %s (%s). Check the store address and the SSL certificate.';
$_['error_check_http']         = 'The address %s answered with HTTP %s. Maintenance mode, a password or a firewall may be blocking it.';
$_['error_check_content']      = 'The address %s did not return the connection file. If maintenance mode is on, switch it off and try again.';
$_['error_check_local']        = 'This store runs on a local address (%s). DoWaba can only connect to a store that is open on the internet.';

// Settings (closed by default)
$_['text_settings']            = 'Settings';
$_['entry_status']             = 'Status';
$_['text_enabled']             = 'Enabled';
$_['text_disabled']            = 'Disabled';
$_['entry_scope_read']         = 'DoWaba can read products, stock, categories, orders and customer records';
$_['entry_scope_write']        = 'DoWaba can create orders';
$_['help_scope_write']         = 'Off by default. When it is on, the assistant shows the order summary to the customer first and creates the order only after the customer confirms. Orders arrive as guest orders with cash on delivery and status Pending.';
$_['entry_ip_whitelist']       = 'Allowed IP addresses';
$_['help_ip_whitelist']        = 'Leave this empty unless you need it. If you use it, DoWaba connects from: %s';
$_['warning_ip_whitelist']     = 'The allowed IP list does not contain any current DoWaba address, so DoWaba requests are rejected. Empty the list or add the addresses shown under Settings.';
$_['entry_audit_retention']    = 'Keep the request log for (days)';
$_['button_save']              = 'Save';
$_['button_cancel']            = 'Cancel';

// Manual connection (closed by default)
$_['text_manual']              = 'Connect manually';
$_['text_manual_desc']         = 'Use this only if the button above does not work. In DoWaba open the "Connect your store" page and paste these two values.';
$_['entry_manifest_url']       = 'Manifest URL';
$_['entry_api_key_prefix']     = 'API key';
$_['text_key_none']            = 'No key yet';
$_['text_key_hidden']          = '... (the full key is not stored)';
$_['button_regenerate']        = 'Create a new key';
$_['text_confirm_regenerate']  = 'The current key will stop working right away. Continue?';
$_['help_api_key']             = 'Copy this key now. It is shown only once.';
$_['button_copy']              = 'Copy';
$_['text_copied']              = 'Copied';

// Request log (closed by default)
$_['text_audit_log_title']     = 'Request log';
$_['text_audit_log_desc']      = 'The latest requests from DoWaba.';
$_['text_all_functions']       = 'All functions';
$_['text_all_statuses']        = 'All results';
$_['column_when']              = 'When';
$_['column_function']          = 'Function';
$_['column_ip']                = 'IP address';
$_['column_status']            = 'Result';
$_['column_duration']          = 'ms';
$_['column_error']             = 'Error';
$_['text_no_audit_rows']       = 'No requests yet.';
$_['button_refresh']           = 'Refresh';

// Errors
$_['error_permission']         = 'You do not have permission to change the DoWaba AI module.';
$_['error_invalid_ip']         = 'Invalid IP address: %s';
$_['error_request']            = 'The request failed. Reload the page and try again.';
