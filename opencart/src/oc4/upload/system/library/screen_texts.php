<?php
namespace Opencart\System\Library\Extension\DowabaAi;

final class ScreenTexts {
    const LABELS = [
        'replace_connection',
        'loading', 'retry', 'error_title', 'new_tab', 'open_page',
        'shop_closed', 'support', 'prices', 'panel_open', 'start_title',
        'start_intro', 'start_button', 'start_wait', 'start_sent_title', 'start_sent_shop',
        'start_sent_email', 'start_sent_chat', 'start_sent_nothing', 'start_cost_title', 'start_cost',
        'start_moved', 'problem_local', 'problem_http', 'owner_only', 'setup_title',
        'setup_intro', 'setup_returning', 'email_label', 'terms', 'transfer',
        'read', 'link_terms', 'link_transfer', 'link_privacy', 'privacy_line',
        'ai_title', 'ai_info', 'ai_label', 'ai_off', 'send_code',
        'code_title', 'code_sent', 'code_label', 'code_confirm', 'code_spam',
        'code_again', 'code_wait', 'other_email', 'link_title', 'link_text',
        'link_open', 'link_wait', 'manager_title', 'manager_text', 'assistant_title',
        'assistant_on', 'assistant_off', 'assistant_stopped', 'assistant_on_text', 'assistant_no_channel',
        'assistant_off_text', 'assistant_turn_on', 'assistant_turn_off', 'consent_title', 'consent_allow',
        'try_title', 'try_note', 'try_product', 'try_recommend', 'try_order',
        'try_label', 'try_send', 'try_waiting', 'try_you', 'try_left',
        'credit_title', 'credit_replies', 'credit_low', 'credit_empty', 'credit_own_key',
        'credit_add', 'credit_where', 'account_title', 'account_text', 'account_linked',
        'channels_title', 'channels_intro', 'channels_connected', 'channels_not_connected', 'channels_whatsapp',
        'channels_instagram', 'channels_instagram_hint', 'channels_documents', 'channels_accept', 'channels_read',
        'channels_opened', 'buy_credit', 'credit_amount', 'credit_custom', 'credit_range',
        'credit_est_replies', 'credit_pay_paytr', 'credit_pay_stripe', 'credit_waiting', 'credit_paid',
        'credit_failed', 'credit_open_new_tab', 'credit_cancel', 'credit_panel_link', 'credit_unavailable',
        'credit_checking',
    ];
    const ERRORS = [
        'checkout_failed',
        'unavailable', 'signed_out', 'forbidden', 'not_available', 'unknown_install',
        'https_required', 'shop_unreachable', 'proof_failed', 'invalid_manifest', 'owner_required',
        'manager_required', 'consent_required', 'invalid_email', 'code_sent_recently', 'code_wrong',
        'code_expired', 'expired', 'too_many', 'mail_failed', 'account_disabled',
        'account_not_allowed', 'site_limit', 'not_connected', 'manage_in_panel', 'ai_consent_required',
        'invalid_message', 'test_daily_limit', 'test_too_fast', 'assistant_no_credit', 'assistant_no_answer',
        'documents_required', 'documents_changed', 'busy', 'invalid_channel', 'invalid_amount',
        'invalid_order', 'payment_url',
    ];

    public static function all($language): array {
        $texts = [];
        foreach (self::LABELS as $key) $texts[$key] = $language->get('text_' . $key);
        foreach (self::ERRORS as $key) $texts['errors'][$key] = $language->get('error_screen_' . $key);
        return $texts;
    }
}
