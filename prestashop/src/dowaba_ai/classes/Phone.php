<?php
/**
 * DoWaba AI for PrestaShop - Phone number matching
 *
 * WhatsApp gives the sender number with the country code (33612345678). Shop customers type their
 * number in many ways (06 12 34 56 78, +33 6 12 34 56 78, 0033...). This class compares the two
 * exactly, using the calling code of the address country. No partial match: two people whose
 * numbers share the last digits must never be mixed up.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaPhone
{
    /** Shortest number we accept as an identity (country code included). */
    public const MIN_DIGITS = 8;

    /** From this length, digits that start with the country code are a complete number ("905321234567"). */
    private const MIN_COMPLETE_DIGITS = 11;

    /**
     * Country code => first digits that have two meanings when "+" and the first zero are missing. In Germany
     * 49 211 234567 can be Düsseldorf (+49 211 234567) or a town with the area code 04921. National numbers of
     * these countries have different lengths, so the length does not help.
     */
    private const TWO_MEANINGS = [
        39 => '390', 43 => '43', 46 => '46', 49 => '49', 62 => '62', 95 => '95', 352 => '352', 358 => '358',
    ];

    /**
     * People in these countries do not dial "00" for another country, but 001, 009, 0011, 011... After "001 65..."
     * the country is Singapore (65), not the USA (1). Source: Google libphonenumber.
     */
    private const OTHER_EXIT_CODE = [
        1, 7, 53, 55, 57, 61, 62, 65, 66, 81, 82, 234, 254, 255, 256, 375, 591, 592, 680, 691, 692, 852, 855, 886, 976, 992, 993,
    ];

    /**
     * Italy, Ivory Coast, Benin, Congo, San Marino: the first zero belongs to the number. In Italy 0331 1234567 is a
     * landline and 331 1234567 is the mobile phone of another person.
     */
    private const ZERO_STAYS = [39, 225, 229, 242, 378];

    public static function digits(string $phone): string
    {
        return (string) preg_replace('/\D+/', '', $phone);
    }

    /**
     * @param string $verified Number that comes from the messaging channel, country code included
     * @param string $stored Number typed by the customer in the shop
     * @param int $callPrefix Calling code of the address country, e.g. 33. 0 when it is unknown. A shop can have
     *                        the area code in it: 1809 for the Dominican Republic, 441481 for Guernsey.
     */
    public static function matches(string $verified, string $stored, int $callPrefix): bool
    {
        $verified = self::digits($verified);
        $callPrefix = (int) preg_replace('/^(1|44|358)\d+$/', '$1', (string) $callPrefix);
        if ($callPrefix > 999) { // no calling code is that long
            $callPrefix = 0;
        }

        return strlen($verified) >= self::MIN_DIGITS && $verified === self::international($stored, $callPrefix);
    }

    /** The typed text as an international number. Empty if its meaning is not clear: nothing is guessed. */
    private static function international(string $stored, int $callPrefix): string
    {
        $unclear = '~\d.*[^\d\p{Z}\p{Cc}\p{Cf}\p{Pd}.()/]' // a letter or another sign after a digit: "... ext. 56"
            . '|\d\D*[(/\r\n]\D*(\d\D*){1,5}$' // an extension after a bracket, slash or line break: "... / 56"
            . '|^(?!(.*\p{Z}\p{Pd}\p{Z}){2}).*\d\p{Z}\p{Pd}\p{Z}\D*(\d\D*){1,3}$' // "... - 56", but not "0532 - 123 - 45 - 67"
            . '|(?![0-9])\p{Nd}' // digits of other scripts (０, ٠) would be lost: digits() keeps only 0-9
            . '|\p{L}[+＋]|[+＋]\D*\p{L}~su'; // the plus belongs to a word: "WhatsApp+ 532...", "Tel + SMS: 532..."
        if (0 !== preg_match($unclear, $stored)) {
            return '';
        }
        $stored = str_replace('＋', '+', $stored); // the wide plus sign of Asian keyboards

        // "+33 (0)6 12...": this zero is never dialled, except in countries where it belongs to the number.
        if (!preg_match('/^(00)?(' . implode('|', self::ZERO_STAYS) . ')/', self::digits($stored))) {
            $stored = (string) preg_replace('/^(\D*(00\D*)?\d{1,3}\D*)\(0\)/', '$1', $stored);
        }
        $digits = self::digits($stored);

        // With "+" or "00" the number is complete. A zero after the country code stays: "+39 06..." is correct.
        // Copied numbers can have an invisible character or a word before the plus sign.
        if (preg_match('/^\D*\+/', $stored)) {
            return $digits;
        }
        if ('' === $digits || $callPrefix <= 0) {
            return '';
        }
        if (0 === strpos($digits, '00')) {
            return in_array($callPrefix, self::OTHER_EXIT_CODE, true) ? '' : (string) substr($digits, 2);
        }
        if (0 === strpos($digits, self::TWO_MEANINGS[$callPrefix] ?? ' ')) {
            return '';
        }
        if (0 === strpos($digits, (string) $callPrefix) && strlen($digits) >= self::MIN_COMPLETE_DIGITS) {
            return $digits;
        }

        return $callPrefix . (in_array($callPrefix, self::ZERO_STAYS, true) ? $digits : ltrim($digits, '0'));
    }
}
