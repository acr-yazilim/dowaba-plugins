<?php
namespace Opencart\System\Library\Extension\DowabaAi;

/**
 * Telefon numarası eşleştirme.
 *
 * WhatsApp gönderen numarayı ülke koduyla verir (905321112233). Müşteri mağazaya numarasını başka biçimlerde yazar
 * (0532 111 22 33, +90 532 111 22 33, 0090...). Bu sınıf iki yazımı TAM karşılaştırır. Son haneleri aynı olan iki
 * kişinin karışmaması için kısmi eşleşme yoktur.
 *
 * NOT: OC3 ve OC4 kopyaları sınıf adı dışında birebir aynıdır (test/run.sh denetler).
 */
final class Phone {

    /** Kimlik sayılan en kısa numara (ülke kodu dahil). */
    const MIN_DIGITS = 8;

    /** Ülke koduyla başlayan rakamlar bu uzunluktan sonra tam numaradır ("905321112233"). */
    const MIN_COMPLETE_DIGITS = 11;

    /**
     * Arama kodu => artı işareti ve baştaki sıfır yazılmayınca iki anlama gelen ilk haneler. Almanya'da 49 211 234567
     * hem Düsseldorf (+49 211 234567) hem alan kodu 04921 olan bir ilçe olabilir. Bu ülkelerde numara uzunluğu
     * değişkendir, uzunluğa bakmak ayırmaz.
     */
    const TWO_MEANINGS = [
        39 => '390', 43 => '43', 46 => '46', 49 => '49', 62 => '62', 95 => '95', 352 => '352', 358 => '358',
    ];

    /**
     * Bu ülkelerde yurt dışı "00" ile değil 001, 009, 0011, 011... ile aranır. "001 65..." yazımında ülke ABD (1)
     * değil Singapur'dur (65). Kaynak: Google libphonenumber.
     */
    const OTHER_EXIT_CODE = [
        1, 7, 53, 55, 57, 61, 62, 65, 66, 81, 82, 234, 254, 255, 256, 375, 591, 592, 680, 691, 692, 852, 855, 886, 976, 992, 993,
    ];

    /**
     * İtalya, Fildişi Sahili, Benin, Kongo, San Marino: baştaki sıfır numaranın parçasıdır. İtalya'da 0331 1234567 bir
     * sabit hattır, 331 1234567 ise başka bir kişinin cep telefonudur.
     */
    const ZERO_STAYS = [39, 225, 229, 242, 378];

    /** Arama kodu => ülkeler (ISO 3166 iki harf). Kaynak: Google libphonenumber; AN ve IC OpenCart ülke listesinden. */
    const COUNTRIES = [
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

    public static function digits(string $phone) {
        return (string) preg_replace('/\D+/', '', $phone);
    }

    /** Ülkenin arama kodu, bilinmiyorsa 0. */
    public static function callPrefix(string $isoCode) {
        foreach (self::COUNTRIES as $prefix => $countries) {
            if (in_array(strtoupper($isoCode), explode(' ', $countries), true)) return $prefix;
        }
        return 0;
    }

    /**
     * @param string $verified   Mesajlaşma kanalından gelen, ülke kodlu numara
     * @param string $stored     Müşterinin mağazaya yazdığı numara
     * @param int    $callPrefix Müşterinin ülkesinin arama kodu; 0 = bilinmiyor
     */
    public static function matches(string $verified, string $stored, int $callPrefix) {
        $verified = self::digits($verified);

        return strlen($verified) >= self::MIN_DIGITS && $verified === self::international($stored, $callPrefix);
    }

    /**
     * Büyük harf ve boşluk fark etmez. Türkçedeki dört i harfi (I, ı, İ, i) bir sayılır. İçinde harf olmayan ad
     * ("-", ".") doldurulmuş boş alandır, kanıt sayılmaz.
     */
    public static function isSameName(string $a, string $b) {
        $simple = function (string $name) {
            return mb_strtolower(str_replace(['I', 'ı', 'İ'], 'i', (string) preg_replace('/\s+/u', '', $name)), 'UTF-8');
        };

        return preg_match('/\p{L}/u', $a) === 1 && $simple($a) === $simple($b);
    }

    /** Mağazadaki yazımın ülke kodlu hali. Anlamı kesin değilse boş: tahmin yapılmaz. */
    private static function international(string $stored, int $callPrefix) {
        $unclear = '~\d.*[^\d\p{Z}\p{Cc}\p{Cf}\p{Pd}.()/]' // rakamdan sonra harf ya da başka bir işaret: "... dahili 56"
            . '|\d\D*[(/\r\n]\D*(\d\D*){1,5}$' // ayraç, bölü ya da satır sonundan sonra dahili numara: "... / 56"
            . '|^(?!(.*\p{Z}\p{Pd}\p{Z}){2}).*\d\p{Z}\p{Pd}\p{Z}\D*(\d\D*){1,3}$' // "... - 56"; ama "0532 - 123 - 45 - 67" değil
            . '|(?![0-9])\p{Nd}' // başka yazıların rakamları (０, ٠) kaybolurdu: digits() yalnız 0-9 tutar
            . '|\p{L}[+＋]|[+＋]\D*\p{L}~su'; // artı işareti sözcüğe ait: "WhatsApp+ 532...", "Tel + SMS: 532..."
        if (preg_match($unclear, $stored) !== 0) return '';

        $stored = str_replace('＋', '+', $stored);  // Asya klavyelerindeki geniş artı işareti
        // "+33 (0)6 12": parantezli sıfır çevrilmez. Sıfırın numaraya ait olduğu ülkeler dışında.
        if (!preg_match('/^(00)?(' . implode('|', self::ZERO_STAYS) . ')/', self::digits($stored))) {
            $stored = (string) preg_replace('/^(\D*(00\D*)?\d{1,3}\D*)\(0\)/', '$1', $stored);
        }
        $digits = self::digits($stored);

        // "+" ya da "00" ile yazılan numara tamdır; ülke kodundan sonraki sıfır atılmaz ("+39 06..." doğrudur).
        // Kopyalanan numarada artıdan önce görünmez bir karakter ya da bir sözcük olabilir.
        if (preg_match('/^\D*\+/', $stored)) return $digits;
        if ($digits === '' || $callPrefix <= 0) return '';
        if (strpos($digits, '00') === 0) return in_array($callPrefix, self::OTHER_EXIT_CODE, true) ? '' : substr($digits, 2);
        if (strpos($digits, self::TWO_MEANINGS[$callPrefix] ?? ' ') === 0) return '';
        if (strpos($digits, (string) $callPrefix) === 0 && strlen($digits) >= self::MIN_COMPLETE_DIGITS) return $digits;

        return $callPrefix . (in_array($callPrefix, self::ZERO_STAYS, true) ? $digits : ltrim($digits, '0'));
    }
}
