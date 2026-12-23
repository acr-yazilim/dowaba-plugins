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
    public const MIN_DIGITS = 8;

    /** From this length, digits that start with the country code are a complete number ("905321234567"). */
    private const MIN_COMPLETE_DIGITS = 11;

    /**
     * Country code => first digits that have two meanings when "+" and the first zero are missing. In Germany
     * 49 211 234567 can be Düsseldorf (+49 211 234567) or a town with the area code 04921. National numbers of
     * these countries have different lengths, so the length does not help.
     */
    private const TWO_MEANINGS = [
        '39' => '390', '43' => '43', '46' => '46', '49' => '49', '62' => '62', '95' => '95', '352' => '352',
        '358' => '358',
    ];

    /**
     * People in these countries do not dial "00" for another country, but 001, 009, 0011, 011... After "001 65..."
     * the country is Singapore (65), not the USA (1). Source: Google libphonenumber.
     */
    private const OTHER_EXIT_CODE = [
        '1', '7', '53', '55', '57', '61', '62', '65', '66', '81', '82', '234', '254', '255', '256', '375', '591', '592',
        '680', '691', '692', '852', '855', '886', '976', '992', '993',
    ];

    /**
     * Italy, Ivory Coast, Benin, Congo, San Marino: the first zero belongs to the number. In Italy 0331 1234567 is a
     * landline and 331 1234567 is the mobile phone of another person.
     */
    private const ZERO_STAYS = ['39', '225', '229', '242', '378'];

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
            && $verified === self::international($stored, $country_code);
    }

    /** The typed text as an international number. Empty if its meaning is not clear: nothing is guessed. */
    private static function international(string $stored, string $code): string {
        $unclear = '~\d.*[^\d\p{Z}\p{Cc}\p{Cf}\p{Pd}.()/]' // a letter or another sign after a digit: "... ext. 56"
            . '|\d\D*[(/\r\n]\D*(\d\D*){1,5}$' // an extension after a bracket, slash or line break: "... / 56"
            . '|^(?!(.*\p{Z}\p{Pd}\p{Z}){2}).*\d\p{Z}\p{Pd}\p{Z}\D*(\d\D*){1,3}$' // "... - 56", but not "0532 - 123 - 45 - 67"
            . '|(?![0-9])\p{Nd}' // digits of other scripts (０, ٠) would be lost: digits() keeps only 0-9
            . '|\p{L}[+＋]|[+＋]\D*\p{L}~su'; // the plus belongs to a word: "WhatsApp+ 532...", "Tel + SMS: 532..."
        if (preg_match($unclear, $stored) !== 0) {
            return '';
        }
        $stored = str_replace('＋', '+', $stored); // the wide plus sign of Asian keyboards

        // "+44 (0)20...": this zero is never dialled, except in countries where it belongs to the number.
        if (!preg_match('/^(00)?(' . implode('|', self::ZERO_STAYS) . ')/', self::digits($stored))) {
            $stored = (string) preg_replace('/^(\D*(00\D*)?\d{1,3}\D*)\(0\)/', '$1', $stored);
        }
        $digits = self::digits($stored);

        // With "+" or "00" the number is complete. A zero after the country code stays: "+39 06..." is correct.
        // Copied numbers can have an invisible character or a word before the plus sign.
        if (preg_match('/^\D*\+/', $stored)) {
            return $digits;
        }
        if ($digits === '' || $code === '') {
            return '';
        }
        if (str_starts_with($digits, '00')) {
            return in_array($code, self::OTHER_EXIT_CODE, true) ? '' : substr($digits, 2);
        }
        if (str_starts_with($digits, self::TWO_MEANINGS[$code] ?? ' ')) {
            return '';
        }
        if (str_starts_with($digits, $code) && strlen($digits) >= self::MIN_COMPLETE_DIGITS) {
            return $digits;
        }
        return $code . (in_array($code, self::ZERO_STAYS, true) ? $digits : ltrim($digits, '0'));
    }
}
