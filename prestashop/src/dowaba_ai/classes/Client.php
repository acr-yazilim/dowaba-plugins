<?php
/**
 * DoWaba AI for PrestaShop - Requests to dowaba.com
 *
 * The only place of the module that calls DoWaba. The browser of the shop owner never does.
 * Errors come back as ['error' => code]. The log of the shop gets the code only: no secret, no e-mail
 * address, no text of an answer.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaClient
{
    public const SERVER = 'https://dowaba.com';

    /** An answer has a few KB. A larger one is a mistake and must not fill the memory of the shop. */
    public const MAX_BYTES = 524288;

    /** Normal answers to a person ("the code is wrong"). They are no problem of the shop and not logged. */
    private const NOT_LOGGED = ['not_available', 'code_wrong', 'code_expired', 'code_sent_recently', 'invalid_email', 'invalid_message', 'consent_required', 'documents_required', 'test_too_fast', 'test_daily_limit', 'assistant_no_credit', 'assistant_no_answer'];

    /**
     * @param string $action Last part of the address, e.g. "state"
     * @param array $registration Result of DowabaRegistration::current(), or empty for "register"
     * @param int $seconds Longest time for the whole request
     */
    public static function post(string $action, array $body, array $registration = [], int $seconds = 20): array
    {
        $headers = ['Content-Type: application/json', 'Accept: application/json', 'Expect:'];
        if ($registration) {
            $headers[] = 'Authorization: Bearer ' . $registration['secret'];
            $headers[] = 'X-Dowaba-Install: ' . $registration['install'];
        }

        $text = '';
        $curl = curl_init(self::server() . '/api/store-screen/v1/' . $action);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'DoWaba-PrestaShop',
            CURLOPT_CONNECTTIMEOUT => min(5, $seconds),
            CURLOPT_TIMEOUT => $seconds,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => function ($curl, string $part) use (&$text): int {
                $text .= $part;

                return strlen($text) > self::MAX_BYTES ? 0 : strlen($part); // 0 stops the transfer
            },
        ]);
        $received = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $problem = $received ? 'http ' . $status : 'curl ' . curl_errno($curl);

        $answer = $received ? self::read($status, $text) : ['error' => 'unavailable'];
        if (isset($answer['error']) && !in_array($answer['error'], self::NOT_LOGGED, true)) {
            PrestaShopLogger::addLog('DoWaba AI screen, ' . $action . ': ' . $answer['error'] . ' (' . $problem . ')', 2);
        }

        return $answer;
    }

    /** Turns the answer of the server into an array. Anything unexpected becomes "unavailable". */
    public static function read(int $status, string $text): array
    {
        $answer = json_decode($text, true);
        $answer = is_array($answer) ? $answer : [];
        $error = $answer['error'] ?? null;
        if (is_string($error) && preg_match('/^[a-z_]{1,40}$/D', $error)) {
            return $answer;
        }
        if (404 === $status) {
            return ['error' => 'not_available']; // the server does not know these addresses (yet)
        }

        return $status >= 200 && $status < 300 && $answer && null === $error ? $answer : ['error' => 'unavailable'];
    }

    /** Fixed address. Only the test shops define another one, in config/defines_custom.inc.php. */
    private static function server(): string
    {
        return defined('DOWABA_AI_SERVER') ? DOWABA_AI_SERVER : self::SERVER;
    }
}
