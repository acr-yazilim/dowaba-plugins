<?php
/**
 * Setup screen. Admin::render_page() fills $dowaba_ai:
 *   connected (bool), last_call (Unix time), manifest_url, language (for links to dowaba.com), warnings (string[]), message (string), log (array[])
 */

if (!defined('ABSPATH')) exit;

$dowaba_ai_messages = [
    'saved'        => ['success', __('Settings saved.', 'dowaba-ai-chatbot-for-woocommerce')],
    'disconnected' => ['success', __('The connection is off and the access key is deleted.', 'dowaba-ai-chatbot-for-woocommerce')],
    'bad_ip'       => ['error', __('The list of allowed addresses was not saved, because one of the addresses is not valid. The other settings were saved.', 'dowaba-ai-chatbot-for-woocommerce')],
];
$dowaba_ai_action = admin_url('admin-post.php');
?>
<div class="wrap dowaba-ai">
  <h1><?php esc_html_e('DoWaba AI Chatbot for WooCommerce', 'dowaba-ai-chatbot-for-woocommerce'); ?></h1>

  <?php if (isset($dowaba_ai_messages[$dowaba_ai['message']])) : ?>
    <div class="notice notice-<?php echo esc_attr($dowaba_ai_messages[$dowaba_ai['message']][0]); ?> is-dismissible"><p><?php echo esc_html($dowaba_ai_messages[$dowaba_ai['message']][1]); ?></p></div>
  <?php endif; ?>
  <?php foreach ($dowaba_ai['warnings'] as $dowaba_ai_warning) : ?>
    <div class="notice notice-warning"><p><?php echo esc_html($dowaba_ai_warning); ?></p></div>
  <?php endforeach; ?>

  <div class="dowaba-ai-card">
    <?php if (!$dowaba_ai['connected']) : ?>

      <h2><?php esc_html_e('Connect your store', 'dowaba-ai-chatbot-for-woocommerce'); ?></h2>
      <p class="dowaba-ai-lead"><?php esc_html_e('DoWaba answers your customers on WhatsApp, Instagram, Messenger, Telegram and your website. After you connect, it uses the products, prices and stock of this store.', 'dowaba-ai-chatbot-for-woocommerce'); ?></p>

      <form method="post" action="<?php echo esc_url($dowaba_ai_action); ?>" target="_blank" class="dowaba-ai-connect">
        <input type="hidden" name="action" value="dowaba_ai_connect">
        <?php wp_nonce_field('dowaba_ai_connect'); ?>
        <button type="submit" class="button button-primary button-hero"><?php esc_html_e('Connect to DoWaba', 'dowaba-ai-chatbot-for-woocommerce'); ?></button>
        <button type="submit" name="dowaba_ai_new_account" value="1" class="button button-hero"><?php esc_html_e('I have no account: create one and connect', 'dowaba-ai-chatbot-for-woocommerce'); ?></button>
      </form>
      <p class="description"><?php esc_html_e('DoWaba opens in a new tab. Without an account, press "Sign Up" there. The address and the key of this store are already filled in when you are signed in.', 'dowaba-ai-chatbot-for-woocommerce'); ?></p>

      <h3><?php esc_html_e('What happens when you press the button', 'dowaba-ai-chatbot-for-woocommerce'); ?></h3>
      <ul class="ul-disc">
        <li><?php esc_html_e('The plugin creates an access key and gives it to dowaba.com together with the address of your store. Before that, nothing is sent.', 'dowaba-ai-chatbot-for-woocommerce'); ?></li>
        <li><?php esc_html_e('DoWaba can then read products, stock, categories, orders and customers when it answers a question.', 'dowaba-ai-chatbot-for-woocommerce'); ?></li>
        <li><?php esc_html_e('The chatbot cannot create orders until you allow it below.', 'dowaba-ai-chatbot-for-woocommerce'); ?></li>
        <li><?php esc_html_e('You can disconnect at any time on this page.', 'dowaba-ai-chatbot-for-woocommerce'); ?></li>
      </ul>
      <p>
        <a href="<?php echo esc_url('https://dowaba.com/legal/tos?lang=' . $dowaba_ai['language']); ?>" target="_blank" rel="noopener"><?php esc_html_e('Terms of use', 'dowaba-ai-chatbot-for-woocommerce'); ?></a> ·
        <a href="<?php echo esc_url('https://dowaba.com/legal/aydinlatma?lang=' . $dowaba_ai['language']); ?>" target="_blank" rel="noopener"><?php esc_html_e('Privacy policy', 'dowaba-ai-chatbot-for-woocommerce'); ?></a> ·
        <a href="https://dowaba.com/fiyatlandirma" target="_blank" rel="noopener"><?php esc_html_e('Prices', 'dowaba-ai-chatbot-for-woocommerce'); ?></a>
      </p>

    <?php else : ?>

      <?php if ($dowaba_ai['last_call']) : ?>
        <h2><span class="dashicons dashicons-yes-alt dowaba-ai-ok"></span> <?php esc_html_e('Your store is connected', 'dowaba-ai-chatbot-for-woocommerce'); ?></h2>
        <p>
          <?php
          /* translators: %s: length of time, for example "5 minutes" */
          echo esc_html(sprintf(__('DoWaba last read data from this store %s ago.', 'dowaba-ai-chatbot-for-woocommerce'), human_time_diff($dowaba_ai['last_call'])));
          ?>
        </p>
      <?php else : ?>
        <h2><span class="dashicons dashicons-clock"></span> <?php esc_html_e('Waiting for the first call from DoWaba', 'dowaba-ai-chatbot-for-woocommerce'); ?></h2>
        <p><?php esc_html_e('Finish the connection in the DoWaba tab. If this store was connected before, select "Replace existing connection" there. Then ask your chatbot about a product. If you closed the tab, connect again.', 'dowaba-ai-chatbot-for-woocommerce'); ?></p>
      <?php endif; ?>

      <div class="dowaba-ai-buttons">
        <a class="button button-primary" href="https://dowaba.com/admin" target="_blank" rel="noopener"><?php esc_html_e('Open DoWaba', 'dowaba-ai-chatbot-for-woocommerce'); ?></a>
        <form method="post" action="<?php echo esc_url($dowaba_ai_action); ?>" target="_blank" class="dowaba-ai-connect" data-confirm="confirmReconnect">
          <input type="hidden" name="action" value="dowaba_ai_connect">
          <?php wp_nonce_field('dowaba_ai_connect'); ?>
          <button type="submit" class="button"><?php esc_html_e('Connect again', 'dowaba-ai-chatbot-for-woocommerce'); ?></button>
        </form>
        <form method="post" action="<?php echo esc_url($dowaba_ai_action); ?>" data-confirm="confirmDisconnect">
          <input type="hidden" name="action" value="dowaba_ai_disconnect">
          <?php wp_nonce_field('dowaba_ai_disconnect'); ?>
          <button type="submit" class="button button-link-delete"><?php esc_html_e('Disconnect', 'dowaba-ai-chatbot-for-woocommerce'); ?></button>
        </form>
      </div>

    <?php endif; ?>
  </div>

  <form method="post" action="<?php echo esc_url($dowaba_ai_action); ?>">
    <input type="hidden" name="action" value="dowaba_ai_save">
    <?php wp_nonce_field('dowaba_ai_save'); ?>

    <div class="dowaba-ai-card">
      <h2><?php esc_html_e('Orders from the chat', 'dowaba-ai-chatbot-for-woocommerce'); ?></h2>
      <label><input type="checkbox" name="dowaba_ai_scope_write" value="1" <?php checked(get_option('dowaba_ai_scope_write', 0), 1); ?>> <?php esc_html_e('Let the chatbot create orders', 'dowaba-ai-chatbot-for-woocommerce'); ?></label>
      <p class="description"><?php esc_html_e('The customer first sees the items, the shipping cost and the total. An order is created only after the customer approves them. It waits for payment, and the customer gets a payment link. If this is off, the chatbot sends product and checkout links instead.', 'dowaba-ai-chatbot-for-woocommerce'); ?></p>
      <?php submit_button(__('Save', 'dowaba-ai-chatbot-for-woocommerce'), 'secondary', 'submit', false); ?>
    </div>

    <details class="dowaba-ai-card">
      <summary><?php esc_html_e('Advanced settings', 'dowaba-ai-chatbot-for-woocommerce'); ?></summary>

      <table class="form-table" role="presentation">
        <tr>
          <th scope="row"><?php esc_html_e('Connection test', 'dowaba-ai-chatbot-for-woocommerce'); ?></th>
          <td>
            <button type="button" class="button" id="dowaba-ai-test"><?php esc_html_e('Test the connection', 'dowaba-ai-chatbot-for-woocommerce'); ?></button>
            <p id="dowaba-ai-test-result" role="status"></p>
          </td>
        </tr>
        <tr>
          <th scope="row"><?php esc_html_e('Read access', 'dowaba-ai-chatbot-for-woocommerce'); ?></th>
          <td><label><input type="checkbox" name="dowaba_ai_scope_read" value="1" <?php checked(get_option('dowaba_ai_scope_read', 1), 1); ?>> <?php esc_html_e('The chatbot can read products, stock, orders and customers', 'dowaba-ai-chatbot-for-woocommerce'); ?></label></td>
        </tr>
        <tr>
          <th scope="row"><label for="dowaba-ai-ips"><?php esc_html_e('Allowed addresses', 'dowaba-ai-chatbot-for-woocommerce'); ?></label></th>
          <td>
            <input type="text" id="dowaba-ai-ips" name="dowaba_ai_ip_whitelist" class="regular-text code" value="<?php echo esc_attr(get_option('dowaba_ai_ip_whitelist', '')); ?>">
            <p class="description"><?php esc_html_e('Optional. IP addresses or ranges, separated by commas. Empty: any address with the correct key. Ask DoWaba support for the current addresses. Leave it empty if your store is behind Cloudflare or another proxy.', 'dowaba-ai-chatbot-for-woocommerce'); ?></p>
          </td>
        </tr>
        <tr>
          <th scope="row"><label for="dowaba-ai-retention"><?php esc_html_e('Keep the call log for', 'dowaba-ai-chatbot-for-woocommerce'); ?></label></th>
          <td><input type="number" id="dowaba-ai-retention" name="dowaba_ai_audit_retention_days" class="small-text" min="1" max="365" value="<?php echo esc_attr(get_option('dowaba_ai_audit_retention_days', 30)); ?>"> <?php esc_html_e('days', 'dowaba-ai-chatbot-for-woocommerce'); ?></td>
        </tr>
        <tr>
          <th scope="row"><?php esc_html_e('Connect by copy and paste', 'dowaba-ai-chatbot-for-woocommerce'); ?></th>
          <td>
            <p class="description"><?php esc_html_e('Only if the button above does not work. Paste both values in DoWaba.', 'dowaba-ai-chatbot-for-woocommerce'); ?></p>
            <p>
              <label for="dowaba-ai-manifest"><?php esc_html_e('Manifest URL', 'dowaba-ai-chatbot-for-woocommerce'); ?></label><br>
              <input type="text" id="dowaba-ai-manifest" class="large-text code" readonly value="<?php echo esc_attr($dowaba_ai['manifest_url']); ?>">
              <button type="button" class="button" data-copy="dowaba-ai-manifest"><?php esc_html_e('Copy', 'dowaba-ai-chatbot-for-woocommerce'); ?></button>
            </p>
            <p>
              <button type="button" class="button" id="dowaba-ai-new-key"><?php esc_html_e('Create a new access key', 'dowaba-ai-chatbot-for-woocommerce'); ?></button>
            </p>
            <p id="dowaba-ai-key-box" hidden>
              <label for="dowaba-ai-key"><?php esc_html_e('Access key. It is shown only once.', 'dowaba-ai-chatbot-for-woocommerce'); ?></label><br>
              <input type="text" id="dowaba-ai-key" class="large-text code" readonly value="">
              <button type="button" class="button" data-copy="dowaba-ai-key"><?php esc_html_e('Copy', 'dowaba-ai-chatbot-for-woocommerce'); ?></button>
            </p>
          </td>
        </tr>
      </table>
      <?php submit_button(__('Save', 'dowaba-ai-chatbot-for-woocommerce'), 'secondary', 'submit-advanced', false); ?>

      <h3><?php esc_html_e('Last calls from DoWaba', 'dowaba-ai-chatbot-for-woocommerce'); ?></h3>
      <?php if (!$dowaba_ai['log']) : ?>
        <p><?php esc_html_e('There is no call yet.', 'dowaba-ai-chatbot-for-woocommerce'); ?></p>
      <?php else : ?>
        <div class="dowaba-ai-scroll">
          <table class="widefat striped">
            <thead><tr>
              <th><?php esc_html_e('Time', 'dowaba-ai-chatbot-for-woocommerce'); ?></th>
              <th><?php esc_html_e('Function', 'dowaba-ai-chatbot-for-woocommerce'); ?></th>
              <th><?php esc_html_e('Address', 'dowaba-ai-chatbot-for-woocommerce'); ?></th>
              <th><?php esc_html_e('Result', 'dowaba-ai-chatbot-for-woocommerce'); ?></th>
              <th><?php esc_html_e('Milliseconds', 'dowaba-ai-chatbot-for-woocommerce'); ?></th>
              <th><?php esc_html_e('Error', 'dowaba-ai-chatbot-for-woocommerce'); ?></th>
            </tr></thead>
            <tbody>
              <?php foreach ($dowaba_ai['log'] as $dowaba_ai_row) : ?>
                <tr>
                  <td><?php echo esc_html(get_date_from_gmt($dowaba_ai_row['created_at'])); ?></td>
                  <td><code><?php echo esc_html($dowaba_ai_row['function_slug']); ?></code></td>
                  <td><?php echo esc_html($dowaba_ai_row['request_ip']); ?></td>
                  <td><?php echo esc_html($dowaba_ai_row['status_code']); ?></td>
                  <td><?php echo esc_html($dowaba_ai_row['duration_ms']); ?></td>
                  <td><?php echo esc_html((string) $dowaba_ai_row['error_message']); ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </details>
  </form>

  <p><a href="https://dowaba.com/destek" target="_blank" rel="noopener"><?php esc_html_e('Help and support', 'dowaba-ai-chatbot-for-woocommerce'); ?></a></p>
</div>
