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
    const MIN_DIGITS = 8;

    /**
     * Digits only. "+33 (0)6 12" keeps the trunk zero, see matches().
     */
    public static function digits(string $phone): string
    {
        return (string) preg_replace('/\D+/', '', $phone);
    }

    /**
     * @param string $verified Number that comes from the messaging channel, country code included
     * @param string $stored Number typed by the customer in the shop
     * @param int $callPrefix Calling code of the address country, e.g. 33
     */
    public static function matches(string $verified, string $stored, int $callPrefix): bool
    {
        $verified = self::digits($verified);
        if (strlen($verified) < self::MIN_DIGITS) {
            return false;
        }

        return in_array($verified, self::internationalForms($stored, $callPrefix), true);
    }

    /**
     * Every international form the stored number can stand for.
     *
     * @return string[]
     */
    private static function internationalForms(string $stored, int $callPrefix): array
    {
        // "(0)" is written next to the country code and is never dialled with it.
        $stored = trim(str_replace('(0)', '', $stored));
        $digits = self::digits($stored);
        if ('' === $digits) {
            return [];
        }
        if ('+' === $stored[0]) {
            return [$digits];
        }
        if (0 === strpos($digits, '00')) {
            return [substr($digits, 2)];
        }
        if ($callPrefix <= 0) {
            return [$digits];
        }

        $forms = [
            $callPrefix . $digits, // Italy and Spain: no trunk zero to remove
            $callPrefix . ltrim($digits, '0'), // France, Germany, Turkey...: 06... becomes 336...
        ];
        // The customer may type the country code without a plus sign: 33612345678.
        if (0 === strpos($digits, (string) $callPrefix) && strlen($digits) >= self::MIN_DIGITS + 2) {
            $forms[] = $digits;
        }

        return $forms;
    }
}
