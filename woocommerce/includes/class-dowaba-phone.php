<?php
namespace DowabaAI;

if (!defined('ABSPATH')) exit;

/**
 * Compares phone numbers.
 *
 * WhatsApp gives the number of the sender with the country code: 905321234567. Customers type their number
 * in the shop in many ways: 0532 123 45 67, +90 (532) 123 45 67, 0090 532... Both are brought to the same
 * form and compared completely. Two people whose numbers only end with the same digits are never mixed up.
 */
final class Phone {

    /** The shortest number that counts as a proof, with the country code. */
    private const MIN_DIGITS = 8;

    public static function digits(string $phone): string {
        return (string) preg_replace('/\D+/', '', $phone);
    }

    /**
     * Country code from the list of WooCommerce. "+90" gives "90".
     *
     * The list has two traps:
     *   - The Dominican Republic and Puerto Rico have several entries, so the value can be an array.
     *   - Some entries contain an area code too: "+1809", "+441534", "+35818". With it, the local number 555-1234
     *     would become the number of a person in another area. So only the country code is kept: 1, 44, 358.
     *
     * @param string|string[] $calling_code result of get_country_calling_code()
     */
    public static function country_code($calling_code): string {
        $first = is_array($calling_code) ? reset($calling_code) : $calling_code;
        return (string) preg_replace('/^(1|44|358)\d+$/', '$1', self::digits((string) $first));
    }

    /**
     * @param string $verified      number of the WhatsApp sender, with country code
     * @param string $stored        number that the customer typed in the shop
     * @param string $country_code  code of the customer's country, for example "90". Empty: the country is unknown.
     */
    public static function matches(string $verified, string $stored, string $country_code): bool {
        $verified = self::digits($verified);
        return strlen($verified) >= self::MIN_DIGITS
            && in_array($verified, self::international_forms($stored, $country_code), true);
    }

    /**
     * The typed text as an international number.
     *
     * @return string[] one number, or the possible readings if the country code was not typed clearly
     */
    private static function international_forms(string $stored, string $code): array {
        // "+44 (0)20...": this zero is never dialled. "(+90) 532...": the bracket is not needed.
        $stored = ltrim(str_replace('(0)', '', $stored), " (");
        $digits = self::digits($stored);

        // With "+" or "00" the number is complete and has exactly one meaning. A zero after the country code stays:
        // in Italy it belongs to the number ("+39 06..."). Without it, it would be another number.
        if (str_starts_with($stored, '+')) {
            return [$digits];
        }
        if (str_starts_with($digits, '00')) {
            return [substr($digits, 2)];
        }

        if ($code === '') {
            return []; // Unknown country: nothing is guessed.
        }

        $forms = [
            $code . $digits,             // "532..." and countries that keep the zero (Italy)
            $code . ltrim($digits, '0'), // "0532..."
        ];
        if (str_starts_with($digits, $code) && strlen($digits) >= self::MIN_DIGITS + 2) {
            $forms[] = $digits;          // "90532..." without a plus sign
        }
        return $forms;
    }
}
