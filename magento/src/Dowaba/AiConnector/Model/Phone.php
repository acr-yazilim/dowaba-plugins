<?php
/**
 * Dowaba AI Connector — phone number comparison.
 *
 * WhatsApp gives the number of the sender with the country code: 905321234567. Customers type their
 * number in the shop in many ways: 0532 123 45 67, +90 (532) 123 45 67, 0090 532... Both are brought to
 * the same form and compared completely. Two people whose numbers only end with the same digits are
 * never mixed up.
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Model;

class Phone
{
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

    /** Calling code => countries (ISO 3166). Magento has no such list. Source: Google libphonenumber. */
    private const COUNTRIES = [
        1 => 'AG AI AS BB BM BS CA DM DO GD GU JM KN KY LC MP MS PR SX TC TT US VC VG VI', 7 => 'KZ RU', 20 => 'EG',
        27 => 'ZA', 30 => 'GR', 31 => 'NL', 32 => 'BE', 33 => 'FR', 34 => 'ES IC', 36 => 'HU', 39 => 'IT VA',
        40 => 'RO', 41 => 'CH', 43 => 'AT', 44 => 'GB GG IM JE', 45 => 'DK', 46 => 'SE', 47 => 'NO SJ', 48 => 'PL',
        49 => 'DE', 51 => 'PE', 52 => 'MX', 53 => 'CU', 54 => 'AR', 55 => 'BR', 56 => 'CL', 57 => 'CO', 58 => 'VE',
        60 => 'MY', 61 => 'AU CC CX', 62 => 'ID', 63 => 'PH', 64 => 'NZ', 65 => 'SG', 66 => 'TH', 81 => 'JP',
        82 => 'KR', 84 => 'VN', 86 => 'CN', 90 => 'TR', 91 => 'IN', 92 => 'PK', 93 => 'AF', 94 => 'LK', 95 => 'MM',
        98 => 'IR', 211 => 'SS', 212 => 'EH MA', 213 => 'DZ', 216 => 'TN', 218 => 'LY', 220 => 'GM', 221 => 'SN',
        222 => 'MR', 223 => 'ML', 224 => 'GN', 225 => 'CI', 226 => 'BF', 227 => 'NE', 228 => 'TG', 229 => 'BJ',
        230 => 'MU', 231 => 'LR', 232 => 'SL', 233 => 'GH', 234 => 'NG', 235 => 'TD', 236 => 'CF', 237 => 'CM',
        238 => 'CV', 239 => 'ST', 240 => 'GQ', 241 => 'GA', 242 => 'CG', 243 => 'CD', 244 => 'AO', 245 => 'GW',
        246 => 'IO', 247 => 'AC', 248 => 'SC', 249 => 'SD', 250 => 'RW', 251 => 'ET', 252 => 'SO', 253 => 'DJ',
        254 => 'KE', 255 => 'TZ', 256 => 'UG', 257 => 'BI', 258 => 'MZ', 260 => 'ZM', 261 => 'MG', 262 => 'RE YT',
        263 => 'ZW', 264 => 'NA', 265 => 'MW', 266 => 'LS', 267 => 'BW', 268 => 'SZ', 269 => 'KM', 290 => 'SH TA',
        291 => 'ER', 297 => 'AW', 298 => 'FO', 299 => 'GL', 350 => 'GI', 351 => 'PT', 352 => 'LU', 353 => 'IE',
        354 => 'IS', 355 => 'AL', 356 => 'MT', 357 => 'CY', 358 => 'AX FI', 359 => 'BG', 370 => 'LT', 371 => 'LV',
        372 => 'EE', 373 => 'MD', 374 => 'AM', 375 => 'BY', 376 => 'AD', 377 => 'MC', 378 => 'SM', 380 => 'UA',
        381 => 'RS', 382 => 'ME', 383 => 'XK', 385 => 'HR', 386 => 'SI', 387 => 'BA', 389 => 'MK', 420 => 'CZ',
        421 => 'SK', 423 => 'LI', 500 => 'FK', 501 => 'BZ', 502 => 'GT', 503 => 'SV', 504 => 'HN', 505 => 'NI',
        506 => 'CR', 507 => 'PA', 508 => 'PM', 509 => 'HT', 590 => 'BL GP MF', 591 => 'BO', 592 => 'GY',
        593 => 'EC', 594 => 'GF', 595 => 'PY', 596 => 'MQ', 597 => 'SR', 598 => 'UY', 599 => 'AN BQ CW',
        670 => 'TL', 672 => 'NF', 673 => 'BN', 674 => 'NR', 675 => 'PG', 676 => 'TO', 677 => 'SB', 678 => 'VU',
        679 => 'FJ', 680 => 'PW', 681 => 'WF', 682 => 'CK', 683 => 'NU', 685 => 'WS', 686 => 'KI', 687 => 'NC',
        688 => 'TV', 689 => 'PF', 690 => 'TK', 691 => 'FM', 692 => 'MH', 850 => 'KP', 852 => 'HK', 853 => 'MO',
        855 => 'KH', 856 => 'LA', 880 => 'BD', 886 => 'TW', 960 => 'MV', 961 => 'LB', 962 => 'JO', 963 => 'SY',
        964 => 'IQ', 965 => 'KW', 966 => 'SA', 967 => 'YE', 968 => 'OM', 970 => 'PS', 971 => 'AE', 972 => 'IL',
        973 => 'BH', 974 => 'QA', 975 => 'BT', 976 => 'MN', 977 => 'NP', 992 => 'TJ', 993 => 'TM', 994 => 'AZ',
        995 => 'GE', 996 => 'KG', 998 => 'UZ',
    ];

    public function digits(string $phone): string
    {
        return (string) preg_replace('/\D+/', '', $phone);
    }

    /**
     * @param string $verified  number of the WhatsApp sender, with country code
     * @param string $stored    number that the customer typed in the shop
     * @param string $countryId country of the address, for example "TR"
     */
    public function matches(string $verified, string $stored, string $countryId): bool
    {
        $verified = $this->digits($verified);

        return strlen($verified) >= self::MIN_DIGITS
            && $verified === $this->international($stored, $this->callingCode($countryId));
    }

    /** Calling code of a country, or an empty string if it is unknown. */
    private function callingCode(string $countryId): string
    {
        foreach (self::COUNTRIES as $code => $countries) {
            if (in_array(strtoupper($countryId), explode(' ', $countries), true)) {
                return (string) $code;
            }
        }
        return '';
    }

    /** The typed text as an international number. Empty if its meaning is not clear: nothing is guessed. */
    private function international(string $stored, string $code): string
    {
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
        if (!preg_match('/^(00)?(' . implode('|', self::ZERO_STAYS) . ')/', $this->digits($stored))) {
            $stored = (string) preg_replace('/^(\D*(00\D*)?\d{1,3}\D*)\(0\)/', '$1', $stored);
        }
        $digits = $this->digits($stored);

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
