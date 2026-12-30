<?php
/**
 * DoWaba AI for PrestaShop - Texts of the screen
 *
 * views/js/screen.js contains no texts, it gets them from here in the language of the employee. Words in
 * {braces} are filled in by the script. Translations: i18n/texts.json.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaScreenTexts
{
    public static function all(Module $module): array
    {
        return self::general($module) + self::account($module) + self::assistant($module) + self::channels($module) + ['errors' => self::errors($module)];
    }

    private static function general(Module $module): array
    {
        return [
            'loading' => $module->l('Loading…', 'ScreenTexts'),
            'retry' => $module->l('Try again', 'ScreenTexts'),
            'error_title' => $module->l('That did not work', 'ScreenTexts'),
            'new_tab' => $module->l('opens in a new tab', 'ScreenTexts'),
            'open_page' => $module->l('Open the page', 'ScreenTexts'),
            'shop_closed' => $module->l('The shop is in maintenance mode. The assistant gets no answers until you enable the shop.', 'ScreenTexts'),
            'support' => $module->l('Do you need help? Write to DoWaba', 'ScreenTexts'),
            'prices' => $module->l('See the prices', 'ScreenTexts'),
            'panel_open' => $module->l('Open the DoWaba panel', 'ScreenTexts'),

            'start_title' => $module->l('Let an assistant answer your customers', 'ScreenTexts'),
            'start_intro' => $module->l('DoWaba answers your customers on WhatsApp and Instagram. It looks up products, stock and order status in your shop. You set everything up on this page.', 'ScreenTexts'),
            'start_button' => $module->l('Start', 'ScreenTexts'),
            'start_wait' => $module->l('DoWaba is checking the address of your shop. This takes a few seconds.', 'ScreenTexts'),
            'start_sent_title' => $module->l('What DoWaba receives', 'ScreenTexts'),
            'start_sent_shop' => $module->l('When you click Start: name, address, country and currency of this shop, and the name of one product.', 'ScreenTexts'),
            'start_sent_email' => $module->l('In the next step: the email address you type in. Your account is opened with it.', 'ScreenTexts'),
            'start_sent_chat' => $module->l('Later, with every question in the chat: the products and orders the answer needs.', 'ScreenTexts'),
            'start_sent_nothing' => $module->l('Nothing is sent before you click Start.', 'ScreenTexts'),
            'start_cost_title' => $module->l('What it costs', 'ScreenTexts'),
            'start_cost' => $module->l('The module has no monthly fee. The AI answers cost money: they are paid from credit that you add on DoWaba. A new account normally gets a small starting credit, so that you can try the assistant.', 'ScreenTexts'),
            'start_moved' => $module->l('This shop was connected under another address: {address}. Click Start to connect the new address.', 'ScreenTexts'),
            'problem_local' => $module->l('DoWaba cannot reach this shop, because its address works only on your own network. Use the module on the live shop.', 'ScreenTexts'),
            'problem_http' => $module->l('The shop address has no SSL (https). Switch on SSL in the general settings of the shop, then open this page again.', 'ScreenTexts'),
            'problem_multistore' => $module->l('You have several shops. First choose the shop you want to connect in the bar at the top of this page.', 'ScreenTexts'),
            'owner_only' => $module->l('Only the main administrator of the shop can do this step. Please ask them to open this page.', 'ScreenTexts'),
        ];
    }

    private static function account(Module $module): array
    {
        return [
            'setup_title' => $module->l('Open your DoWaba account', 'ScreenTexts'),
            'setup_intro' => $module->l('We send a 6-digit code to your email address. You do not need a password.', 'ScreenTexts'),
            'setup_returning' => $module->l('This shop was connected to DoWaba before. Use the same email address as last time to get your assistant and its settings back.', 'ScreenTexts'),
            'email_label' => $module->l('Email address', 'ScreenTexts'),
            'terms' => $module->l('I accept the Terms of Use.', 'ScreenTexts'),
            'transfer' => $module->l('I consent to my data being transferred to Germany (Hetzner) for hosting and to the USA (Google Gemini, Anthropic Claude) for AI processing.', 'ScreenTexts'),
            'read' => $module->l('Read the documents:', 'ScreenTexts'),
            'link_terms' => $module->l('Terms of Use', 'ScreenTexts'),
            'link_transfer' => $module->l('Data transfer', 'ScreenTexts'),
            'link_privacy' => $module->l('Privacy notice', 'ScreenTexts'),
            'privacy_line' => $module->l('The privacy notice explains how DoWaba processes your personal data.', 'ScreenTexts'),
            'ai_title' => $module->l('Sharing data with AI (optional)', 'ScreenTexts'),
            'ai_info' => $module->l('To let the assistant answer your customers and write summaries, messages, calls and notes are sent to Google (Gemini), OpenAI and Anthropic (Claude). If you choose the ElevenLabs voice assistant, phone calls are also sent to ElevenLabs.', 'ScreenTexts'),
            'ai_label' => $module->l('I allow this sharing.', 'ScreenTexts'),
            'ai_off' => $module->l('Without this permission the assistant does not answer. You can also give it later on this page.', 'ScreenTexts'),
            'send_code' => $module->l('Send me the code', 'ScreenTexts'),

            'code_title' => $module->l('Type in the code from the email', 'ScreenTexts'),
            'code_sent' => $module->l('We sent a 6-digit code to {email}. It is valid until {time}.', 'ScreenTexts'),
            'code_label' => $module->l('6-digit code', 'ScreenTexts'),
            'code_confirm' => $module->l('Confirm', 'ScreenTexts'),
            'code_spam' => $module->l('No email? Please look in the spam folder too.', 'ScreenTexts'),
            'code_again' => $module->l('Send a new code', 'ScreenTexts'),
            'code_wait' => $module->l('You can ask for a new code in {seconds} seconds.', 'ScreenTexts'),
            'other_email' => $module->l('Use another email address', 'ScreenTexts'),

            'link_title' => $module->l('You already have a DoWaba account', 'ScreenTexts'),
            'link_text' => $module->l('There is already an account with {email}. Open DoWaba, sign in, choose your business and confirm this shop.', 'ScreenTexts'),
            'link_open' => $module->l('Open DoWaba', 'ScreenTexts'),
            'link_wait' => $module->l('Then come back here. This page goes on by itself.', 'ScreenTexts'),

            'manager_title' => $module->l('Confirm this browser once', 'ScreenTexts'),
            'manager_text' => $module->l('To connect channels, add credit or open the DoWaba panel, you need a code. We send it to the email address of the account: {email}', 'ScreenTexts'),
        ];
    }

    private static function assistant(Module $module): array
    {
        return [
            'assistant_title' => $module->l('Assistant', 'ScreenTexts'),
            'assistant_on' => $module->l('On', 'ScreenTexts'),
            'assistant_off' => $module->l('Off', 'ScreenTexts'),
            'assistant_stopped' => $module->l('Stopped', 'ScreenTexts'),
            'assistant_on_text' => $module->l('The assistant answers messages on your connected channels.', 'ScreenTexts'),
            'assistant_no_channel' => $module->l('The assistant is ready. Connect a channel so that it can answer your customers.', 'ScreenTexts'),
            'assistant_off_text' => $module->l('The assistant is off. Your customers get no automatic answers.', 'ScreenTexts'),
            'assistant_turn_on' => $module->l('Turn on', 'ScreenTexts'),
            'assistant_turn_off' => $module->l('Turn off', 'ScreenTexts'),
            'consent_title' => $module->l('The assistant needs your permission', 'ScreenTexts'),
            'consent_allow' => $module->l('Allow', 'ScreenTexts'),

            'try_title' => $module->l('Try your assistant', 'ScreenTexts'),
            'try_note' => $module->l('Ask what a customer would ask. Only you see this chat. Test questions use your credit.', 'ScreenTexts'),
            'try_product' => $module->l('Can you tell me about {product}?', 'ScreenTexts'),
            'try_recommend' => $module->l('Which products do you recommend?', 'ScreenTexts'),
            'try_order' => $module->l('Where is my order?', 'ScreenTexts'),
            'try_label' => $module->l('Your question', 'ScreenTexts'),
            'try_send' => $module->l('Send', 'ScreenTexts'),
            'try_waiting' => $module->l('The assistant is writing…', 'ScreenTexts'),
            'try_you' => $module->l('You', 'ScreenTexts'),
            'try_left' => $module->l('Test questions left today: {count}', 'ScreenTexts'),

            'credit_title' => $module->l('Credit', 'ScreenTexts'),
            'credit_replies' => $module->l('Enough for about {count} answers', 'ScreenTexts'),
            'credit_low' => $module->l('Your credit is almost used up. Without credit the assistant stops.', 'ScreenTexts'),
            'credit_empty' => $module->l('Your credit is used up, so the assistant does not answer. Add credit and it goes on.', 'ScreenTexts'),
            'credit_own_key' => $module->l('You use your own AI key. Your AI provider bills the answers.', 'ScreenTexts'),
            'credit_add' => $module->l('Add credit', 'ScreenTexts'),
            'credit_where' => $module->l('You add credit in the DoWaba panel. It opens in a new tab.', 'ScreenTexts'),

            'account_title' => $module->l('Account', 'ScreenTexts'),
            'account_text' => $module->l('Conversations, the instructions for the assistant and all other settings are in the DoWaba panel.', 'ScreenTexts'),
            'account_linked' => $module->l('This shop belongs to {business} on DoWaba. You manage the assistant in the DoWaba panel.', 'ScreenTexts'),
        ];
    }

    private static function channels(Module $module): array
    {
        return [
            'channels_title' => $module->l('Channels', 'ScreenTexts'),
            'channels_intro' => $module->l('Connect the channels your customers write to.', 'ScreenTexts'),
            'channels_connected' => $module->l('Connected', 'ScreenTexts'),
            'channels_not_connected' => $module->l('Not connected', 'ScreenTexts'),
            'channels_whatsapp' => $module->l('Connect WhatsApp', 'ScreenTexts'),
            'channels_instagram' => $module->l('Connect Instagram', 'ScreenTexts'),
            'channels_instagram_hint' => $module->l('Instagram needs a professional account. If yours is a personal one, first switch it for free in the settings of the Instagram app.', 'ScreenTexts'),
            'channels_documents' => $module->l('Before you connect a channel, please read and accept:', 'ScreenTexts'),
            'channels_accept' => $module->l('I accept: {title}', 'ScreenTexts'),
            'channels_read' => $module->l('Read the document', 'ScreenTexts'),
            'channels_opened' => $module->l('Finish the connection in the new tab. This page is updated when you come back.', 'ScreenTexts'),
        ];
    }

    /** Error codes of DoWaba. "unavailable" is used for every code without its own text. */
    private static function errors(Module $module): array
    {
        return [
            'unavailable' => $module->l('We could not finish this right now. Please try again in a moment.', 'ScreenTexts'),
            'signed_out' => $module->l('You are no longer signed in to your shop. Please reload the page.', 'ScreenTexts'),
            'forbidden' => $module->l('Your shop account has no permission for this module.', 'ScreenTexts'),
            'not_available' => $module->l('This screen is not open for your shop yet. You can connect the shop by hand: follow the steps below.', 'ScreenTexts'),
            'unknown_install' => $module->l('This shop is no longer connected to DoWaba. Click Start to connect it again.', 'ScreenTexts'),
            'https_required' => $module->l('The shop address has no SSL (https). Switch on SSL in the general settings of the shop, then open this page again.', 'ScreenTexts'),
            'shop_unreachable' => $module->l('DoWaba could not reach your shop. Is the shop protected by a password or a firewall? Ask your hosting company, then try again.', 'ScreenTexts'),
            'proof_failed' => $module->l('DoWaba reached another shop at this address. Check the shop address in the settings below, then try again.', 'ScreenTexts'),
            'invalid_manifest' => $module->l('The shop address in the settings does not match your shop. Check it below, then try again.', 'ScreenTexts'),
            'owner_required' => $module->l('Only the main administrator of the shop can do this step. Please ask them to open this page.', 'ScreenTexts'),
            'manager_required' => $module->l('Please confirm this browser with a code first.', 'ScreenTexts'),
            'consent_required' => $module->l('Please tick the two required boxes.', 'ScreenTexts'),
            'invalid_email' => $module->l('Please check the email address.', 'ScreenTexts'),
            'code_sent_recently' => $module->l('We have just sent you a code. Please wait a minute before you ask for a new one.', 'ScreenTexts'),
            'code_wrong' => $module->l('This code is not right. Please check it and type it in again.', 'ScreenTexts'),
            'code_expired' => $module->l('This code is no longer valid. Please ask for a new one.', 'ScreenTexts'),
            'expired' => $module->l('The time for this step is over. Please type in your email address again.', 'ScreenTexts'),
            'too_many' => $module->l('Too many tries. Please wait a while and try again.', 'ScreenTexts'),
            'mail_failed' => $module->l('We could not send the email. Please check the address and try again.', 'ScreenTexts'),
            'account_disabled' => $module->l('This DoWaba account is closed, so the shop cannot use it.', 'ScreenTexts'),
            'account_not_allowed' => $module->l('This DoWaba account cannot be connected here. Please use another email address.', 'ScreenTexts'),
            'site_limit' => $module->l('Your DoWaba account cannot have another business.', 'ScreenTexts'),
            'not_connected' => $module->l('The shop is not connected yet. Please reload the page.', 'ScreenTexts'),
            'manage_in_panel' => $module->l('This shop uses an existing DoWaba account. Please change this in the DoWaba panel.', 'ScreenTexts'),
            'ai_consent_required' => $module->l('Please allow the assistant to use AI first.', 'ScreenTexts'),
            'invalid_message' => $module->l('Please write a question with up to 500 characters.', 'ScreenTexts'),
            'test_daily_limit' => $module->l('You have used all test questions for today. You can go on tomorrow.', 'ScreenTexts'),
            'test_too_fast' => $module->l('That was very fast. Please wait a minute and try again.', 'ScreenTexts'),
            'assistant_no_credit' => $module->l('Your credit is used up, so the assistant does not answer. Add credit and it goes on.', 'ScreenTexts'),
            'assistant_no_answer' => $module->l('The assistant could not answer this time. Please try again.', 'ScreenTexts'),
            'documents_required' => $module->l('Please accept the documents first.', 'ScreenTexts'),
            'documents_changed' => $module->l('A document has changed. Please read the new version and accept it.', 'ScreenTexts'),
            'busy' => $module->l('This is already running. Please try again in a few seconds.', 'ScreenTexts'),
        ];
    }
}
